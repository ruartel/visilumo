<?php

namespace App\Modules\Integrations\Budget;

use App\Enums\Feature;
use App\Models\ApiBudget;
use App\Models\Organization;
use App\Models\ProviderRequest;
use App\Models\ProviderSetting;
use App\Modules\Ai\AiSettings;
use App\Modules\Billing\EntitlementService;
use App\Modules\Integrations\Exceptions\ApiCallBlocked;
use App\Modules\Integrations\Exceptions\TransientProviderError;
use App\Modules\Integrations\Support\UsageContext;
use App\Modules\Settings\SystemSettings;
use Illuminate\Support\Facades\DB;

/**
 * Atomic API budget reservations.
 *
 * Every paid request first reserves its estimated cost against all applicable budgets:
 * global daily, global monthly, provider daily, organization monthly (plan) and per scan.
 * Each reservation is a single conditional UPDATE (spent + reserved + amount <= limit), so concurrent
 * workers can never jointly overspend, and the transaction only lasts for those UPDATEs: no
 * transaction is held open during the API call. After the call the reservation is settled with the
 * actual cost (or the estimate when the provider does not report cost, including for failed requests:
 * failed requests are never assumed to be free). Stale reservations are settled by reconcile().
 */
class ApiBudgetService
{
    public const MONTHLY_BUDGET_KEY = 'api.monthly_budget_micros';

    public function __construct(
        private readonly SystemSettings $settings,
        private readonly EntitlementService $entitlements,
        private readonly UsageContext $context,
    ) {}

    /**
     * @throws ApiCallBlocked when any budget would be exceeded
     * @throws TransientProviderError when an identical request is already in flight
     */
    public function reserve(string $provider, string $operation, int $estimateMicros, string $requestHash, ?string $requestType = null): ProviderRequest
    {
        $inFlight = ProviderRequest::query()
            ->where('request_hash', $requestHash)
            ->where('status', ProviderRequest::STATUS_RESERVED)
            ->where('created_at', '>=', now()->subMinutes(2))
            ->exists();
        if ($inFlight) {
            throw new TransientProviderError('duplicate_in_flight');
        }

        $budgets = $this->applicableBudgets($provider);
        $estimateMicros = max(0, $estimateMicros);

        return DB::transaction(function () use ($provider, $operation, $estimateMicros, $requestHash, $requestType, $budgets) {
            $ids = [];
            foreach ($budgets as $budget) {
                $row = $this->row($budget['scope'], $budget['scope_id'], $budget['period'], $budget['period_key']);
                $limit = $budget['limit'];

                $affected = DB::table('api_budgets')
                    ->where('id', $row)
                    ->when($limit !== null, fn ($q) => $q->whereRaw('spent_micros + reserved_micros + ? <= ?', [$estimateMicros, $limit]))
                    ->update([
                        'reserved_micros' => DB::raw('reserved_micros + '.$estimateMicros),
                        'requests' => DB::raw('requests + 1'),
                        'limit_micros' => $limit,
                        'updated_at' => now(),
                    ]);

                if ($affected === 0) {
                    // Rolls back the reservations already made on other budgets.
                    throw ApiCallBlocked::budgetExceeded($budget['scope'].':'.$budget['period']);
                }
                $ids[] = $row;
            }

            return ProviderRequest::create($this->context->attributes() + [
                'provider' => $provider,
                'operation' => $operation,
                'request_type' => $requestType,
                'request_hash' => $requestHash,
                'status' => ProviderRequest::STATUS_RESERVED,
                'estimated_cost_micros' => $estimateMicros,
                'budget_ids' => $ids,
            ]);
        });
    }

    /**
     * Converts the reservation into spend. $actualMicros NULL = provider did not report a cost: the estimate is charged.
     *
     * @param  array<string, mixed>|null  $cacheableResponse  normalized response, stored only when $cacheMinutes > 0
     */
    public function settle(
        ProviderRequest $request,
        bool $success,
        ?int $actualMicros = null,
        ?int $httpStatus = null,
        ?int $durationMs = null,
        ?string $errorCode = null,
        ?array $cacheableResponse = null,
        int $cacheMinutes = 0,
    ): ProviderRequest {
        $cost = max(0, $actualMicros ?? $request->estimated_cost_micros);

        DB::transaction(function () use ($request, $success, $cost, $httpStatus, $durationMs, $errorCode, $cacheableResponse, $cacheMinutes) {
            $locked = ProviderRequest::query()->whereKey($request->getKey())->lockForUpdate()->first();
            if (! $locked || $locked->status !== ProviderRequest::STATUS_RESERVED) {
                return; // Already settled (e.g. by reconcile): never double count.
            }

            $this->moveReservation($locked, $cost);

            $locked->forceFill([
                'status' => $success ? ProviderRequest::STATUS_SUCCEEDED : ProviderRequest::STATUS_FAILED,
                'actual_cost_micros' => $cost,
                'http_status' => $httpStatus,
                'duration_ms' => $durationMs,
                'error_code' => $errorCode,
                'response' => $success && $cacheMinutes > 0 ? $cacheableResponse : null,
                'cache_expires_at' => $success && $cacheMinutes > 0 ? now()->addMinutes($cacheMinutes) : null,
            ])->save();

            $request->setRawAttributes($locked->getAttributes(), true);
        });

        return $request;
    }

    /** Gives a reservation back in full: only when the request was never sent. */
    public function release(ProviderRequest $request, string $reason): void
    {
        DB::transaction(function () use ($request, $reason) {
            $locked = ProviderRequest::query()->whereKey($request->getKey())->lockForUpdate()->first();
            if (! $locked || $locked->status !== ProviderRequest::STATUS_RESERVED) {
                return;
            }
            $this->moveReservation($locked, null);
            $locked->forceFill(['status' => ProviderRequest::STATUS_RELEASED, 'actual_cost_micros' => 0, 'error_code' => $reason])->save();
        });
    }

    /** Settles reservations older than the stale window at their estimate. Returns how many were settled. */
    public function reconcile(): int
    {
        $cutoff = now()->subMinutes((int) config('visilumo.cost_control.stale_reservation_minutes', 30));
        $count = 0;

        ProviderRequest::query()
            ->where('status', ProviderRequest::STATUS_RESERVED)
            ->where('created_at', '<', $cutoff)
            ->orderBy('id')
            ->each(function (ProviderRequest $request) use (&$count) {
                $this->settle($request, false, null, null, null, 'reconciled_stale');
                $count++;
            });

        return $count;
    }

    /**
     * Would $estimateMicros fit in every applicable budget right now? Used for scan admission only;
     * each request still reserves atomically.
     */
    public function canAfford(int $estimateMicros, ?Organization $organization = null): bool
    {
        if ($estimateMicros <= 0) {
            return true;
        }

        foreach ($this->applicableBudgets(null, $organization) as $budget) {
            if ($budget['limit'] === null) {
                continue;
            }
            $row = ApiBudget::query()
                ->where(['scope' => $budget['scope'], 'scope_id' => $budget['scope_id'], 'period' => $budget['period'], 'period_key' => $budget['period_key']])
                ->first();
            $used = $row ? $row->spent_micros + $row->reserved_micros : 0;
            if ($used + $estimateMicros > $budget['limit']) {
                return false;
            }
        }

        return true;
    }

    public function monthlyBudgetMicros(): ?int
    {
        $value = $this->settings->get(self::MONTHLY_BUDGET_KEY, config('visilumo.cost_control.monthly_budget_micros'));

        return $value === null ? null : (int) $value;
    }

    /** @return list<array{scope: string, scope_id: int, period: string, period_key: string, limit: int|null}> */
    public function applicableBudgets(?string $provider, ?Organization $organization = null): array
    {
        $day = now()->toDateString();
        $month = now()->format('Y-m');

        $budgets = [
            ['scope' => 'global', 'scope_id' => 0, 'period' => 'daily', 'period_key' => $day, 'limit' => $this->settings->dailyApiBudgetMicros()],
            ['scope' => 'global', 'scope_id' => 0, 'period' => 'monthly', 'period_key' => $month, 'limit' => $this->monthlyBudgetMicros()],
        ];

        if ($provider !== null) {
            $budgets[] = [
                'scope' => 'provider:'.$provider, 'scope_id' => 0, 'period' => 'daily', 'period_key' => $day,
                'limit' => ProviderSetting::query()->where('provider', $provider)->value('daily_budget_micros'),
            ];
        }

        $organizationId = $organization?->getKey() ?? $this->context->organizationId();
        if ($organizationId) {
            $organization ??= Organization::query()->find($organizationId);
            if ($organization) {
                $budgets[] = [
                    'scope' => 'organization', 'scope_id' => (int) $organizationId, 'period' => 'monthly', 'period_key' => $month,
                    'limit' => $this->entitlements->limit($organization, Feature::ApiBudgetMicrosPerMonth),
                ];
            }
        }

        if ($this->context->isAi()) {
            $budgets = array_merge($budgets, $this->aiBudgets($organizationId ? ($organization ?? Organization::query()->find($organizationId)) : null, $day, $month));
        }

        if ($scanId = $this->context->scanId()) {
            $budgets[] = [
                'scope' => 'scan', 'scope_id' => $scanId, 'period' => 'scan', 'period_key' => 'scan',
                'limit' => (int) config('visilumo.cost_control.scan_budget_micros', 500_000),
            ];
        }

        return $budgets;
    }

    /**
     * Extra budgets for AI calls (Phase 3): global AI daily and monthly, organization AI monthly (plan),
     * business AI monthly and per task type daily. All runtime-editable (AiSettings); NULL = no cap.
     *
     * @return list<array{scope: string, scope_id: int, period: string, period_key: string, limit: int|null}>
     */
    private function aiBudgets(?Organization $organization, string $day, string $month): array
    {
        $ai = app(AiSettings::class);
        $budgets = [
            ['scope' => 'ai:global', 'scope_id' => 0, 'period' => 'daily', 'period_key' => $day, 'limit' => $ai->dailyBudgetMicros()],
            ['scope' => 'ai:global', 'scope_id' => 0, 'period' => 'monthly', 'period_key' => $month, 'limit' => $ai->monthlyBudgetMicros()],
        ];

        if ($organization) {
            $budgets[] = [
                'scope' => 'ai:organization', 'scope_id' => (int) $organization->getKey(), 'period' => 'monthly', 'period_key' => $month,
                'limit' => $this->entitlements->limit($organization, Feature::AiBudgetMicrosPerMonth),
            ];
        }

        if ($businessId = $this->context->businessId()) {
            $budgets[] = ['scope' => 'ai:business', 'scope_id' => $businessId, 'period' => 'monthly', 'period_key' => $month, 'limit' => $ai->businessMonthlyBudgetMicros()];
        }

        if ($task = $this->context->aiAttributes()['task_type'] ?? null) {
            $budgets[] = ['scope' => 'ai:task:'.$task, 'scope_id' => 0, 'period' => 'daily', 'period_key' => $day, 'limit' => $ai->taskDailyBudgetMicros($task)];
        }

        return $budgets;
    }

    private function moveReservation(ProviderRequest $request, ?int $spentMicros): void
    {
        foreach ($request->budget_ids ?? [] as $id) {
            DB::table('api_budgets')->where('id', $id)->update([
                'reserved_micros' => DB::raw('GREATEST(CAST(reserved_micros AS SIGNED) - '.(int) $request->estimated_cost_micros.', 0)'),
                'spent_micros' => DB::raw('spent_micros + '.(int) ($spentMicros ?? 0)),
                'updated_at' => now(),
            ]);
        }
    }

    private function row(string $scope, int $scopeId, string $period, string $periodKey): int
    {
        $keys = ['scope' => $scope, 'scope_id' => $scopeId, 'period' => $period, 'period_key' => $periodKey];
        DB::table('api_budgets')->insertOrIgnore($keys + ['created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('api_budgets')->where($keys)->value('id');
    }
}
