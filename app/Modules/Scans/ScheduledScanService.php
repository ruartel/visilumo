<?php

namespace App\Modules\Scans;

use App\Enums\BusinessStatus;
use App\Enums\Feature;
use App\Enums\ScanTrigger;
use App\Enums\ScanType;
use App\Models\Business;
use App\Modules\Billing\EntitlementService;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use App\Modules\Scans\Exceptions\ScanAlreadyRunning;
use App\Modules\Scans\Exceptions\ScanBudgetUnavailable;
use App\Support\Tenancy\TenantContext;

/**
 * Starts automatic scans. A business is scanned when it opted in (scan_frequency) AND its plan allows
 * automatic scans (Feature::ScanFrequencyDays > 0). The effective interval is the longer of the two,
 * so a plan can never be exceeded by a business preference.
 */
class ScheduledScanService
{
    public const FREQUENCY_DAYS = ['weekly' => 7, 'monthly' => 30];

    public function __construct(
        private readonly ScanService $scans,
        private readonly EntitlementService $entitlements,
        private readonly TenantContext $tenant,
    ) {}

    /** @return array{started: int, skipped: int} */
    public function runDue(int $limit = 50): array
    {
        $started = $skipped = 0;

        $due = Business::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('status', BusinessStatus::Active->value)
            ->whereNotNull('scan_frequency')
            ->where(fn ($q) => $q->whereNull('next_scan_at')->orWhere('next_scan_at', '<=', now()))
            ->orderByRaw('next_scan_at IS NULL DESC, next_scan_at ASC')
            ->limit($limit)
            ->with('organization')
            ->get();

        foreach ($due as $business) {
            $interval = $this->intervalDays($business);
            if ($interval === null) {
                // Plan has no automatic scans: stop scheduling until the business/plan changes.
                $business->forceFill(['next_scan_at' => null, 'scan_frequency' => null])->save();
                $skipped++;

                continue;
            }

            try {
                $this->tenant->runAs($business->organization, fn () => $this->scans->start($business, null, ScanType::Scheduled, ScanTrigger::Scheduled));
                $next = now()->addDays($interval);
                $started++;
            } catch (ScanAlreadyRunning) {
                $next = now()->addHour();
                $skipped++;
            } catch (FeatureLimitExceeded|ScanBudgetUnavailable) {
                $next = now()->addDay(); // quota or budget: try again tomorrow, never overspend
                $skipped++;
            }

            $business->forceFill(['next_scan_at' => $next])->save();
        }

        return ['started' => $started, 'skipped' => $skipped];
    }

    /** Effective interval in days, or null when the plan does not allow automatic scans. */
    public function intervalDays(Business $business): ?int
    {
        $planDays = $this->entitlements->limit($business->organization, Feature::ScanFrequencyDays);
        $wanted = self::FREQUENCY_DAYS[$business->scan_frequency] ?? null;
        if ($planDays === 0 || $wanted === null) {
            return null;
        }

        return max($planDays ?? 1, $wanted);
    }
}
