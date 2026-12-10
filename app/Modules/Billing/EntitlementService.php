<?php

namespace App\Modules\Billing;

use App\Enums\Feature;
use App\Models\Organization;
use App\Models\OrganizationFeatureOverride;
use App\Models\Plan;
use App\Models\UsageCounter;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use Illuminate\Support\Facades\DB;

/**
 * Single source of truth for "is this organization allowed to do X".
 *
 * Resolution order for a limit:
 *   1. Active, non-expired organization override (set by super admin; used for AGENCY deals)
 *   2. Plan of the organization's active subscription
 *   3. Default plan (FREE) when there is no active subscription
 *
 * NULL = unlimited, 0 = disabled.
 */
class EntitlementService
{
    /** @var array<int, Plan> */
    private array $planCache = [];

    public function planFor(Organization $organization): Plan
    {
        return $this->planCache[$organization->getKey()] ??= $this->resolvePlan($organization);
    }

    public function limit(Organization $organization, Feature $feature): ?int
    {
        $override = OrganizationFeatureOverride::query()
            ->where('organization_id', $organization->getKey())
            ->where('feature', $feature->value)
            ->current()
            ->first();

        if ($override) {
            return $override->limit_value;
        }

        return $this->planFor($organization)->limitFor($feature);
    }

    public function enabled(Organization $organization, Feature $feature): bool
    {
        return $this->limit($organization, $feature) !== 0;
    }

    /** Count-based check: may the organization have one more of $feature given $currentCount? */
    public function allowsAnother(Organization $organization, Feature $feature, int $currentCount): bool
    {
        $limit = $this->limit($organization, $feature);

        return $limit === null || $currentCount < $limit;
    }

    /** @throws FeatureLimitExceeded */
    public function ensureAllowsAnother(Organization $organization, Feature $feature, int $currentCount): void
    {
        if (! $this->allowsAnother($organization, $feature, $currentCount)) {
            throw new FeatureLimitExceeded($feature, $this->limit($organization, $feature));
        }
    }

    public function usage(Organization $organization, Feature $feature, ?string $period = null): int
    {
        return (int) UsageCounter::query()
            ->where('organization_id', $organization->getKey())
            ->where('feature', $feature->value)
            ->where('period', $period ?? $this->currentPeriod())
            ->value('used');
    }

    public function remaining(Organization $organization, Feature $feature): ?int
    {
        $limit = $this->limit($organization, $feature);

        return $limit === null ? null : max(0, $limit - $this->usage($organization, $feature));
    }

    /**
     * Atomically consume monthly quota. Safe under concurrency: the counter row is
     * locked for the duration of the check-and-increment.
     *
     * @throws FeatureLimitExceeded
     */
    public function consume(Organization $organization, Feature $feature, int $amount = 1): int
    {
        $limit = $this->limit($organization, $feature);
        $period = $this->currentPeriod();

        return DB::transaction(function () use ($organization, $feature, $amount, $limit, $period) {
            UsageCounter::query()->insertOrIgnore([
                'organization_id' => $organization->getKey(),
                'feature' => $feature->value,
                'period' => $period,
                'used' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $counter = UsageCounter::query()
                ->where('organization_id', $organization->getKey())
                ->where('feature', $feature->value)
                ->where('period', $period)
                ->lockForUpdate()
                ->firstOrFail();

            if ($limit !== null && $counter->used + $amount > $limit) {
                throw new FeatureLimitExceeded($feature, $limit);
            }

            $counter->increment('used', $amount);

            return $counter->used;
        });
    }

    /** Give quota back, e.g. when a scan fails for reasons outside the customer's control. */
    public function release(Organization $organization, Feature $feature, int $amount = 1): void
    {
        UsageCounter::query()
            ->where('organization_id', $organization->getKey())
            ->where('feature', $feature->value)
            ->where('period', $this->currentPeriod())
            ->where('used', '>=', $amount)
            ->decrement('used', $amount);
    }

    public function forget(Organization $organization): void
    {
        unset($this->planCache[$organization->getKey()]);
    }

    private function currentPeriod(): string
    {
        return now()->format('Y-m');
    }

    private function resolvePlan(Organization $organization): Plan
    {
        $subscription = $organization->activeSubscription()->with('plan.featureLimits')->first();

        if ($subscription?->status->grantsAccess() && $subscription->plan) {
            return $subscription->plan;
        }

        return Plan::query()->with('featureLimits')->where('is_default', true)->first()
            ?? Plan::query()->with('featureLimits')->where('code', Plan::FREE)->firstOrFail();
    }
}
