<?php

namespace App\Modules\Scans;

use App\Enums\ScanStatus;
use App\Models\ApiUsageLog;
use App\Models\ProviderSetting;
use App\Models\Scan;
use App\Models\SystemSetting;
use App\Modules\Integrations\Support\ApiCostGuard;
use App\Modules\Scans\Exceptions\ScanBudgetUnavailable;
use App\Modules\Settings\SystemSettings;

/**
 * Admission control for scans: estimate the cost of a scan's planned provider calls and reserve
 * it against the global daily budget, so concurrent scans cannot jointly overspend.
 * ApiCostGuard still checks every individual paid call.
 */
class ScanBudget
{
    private const LOCK_KEY = 'api.budget_reservation_lock';

    public function __construct(
        private readonly SystemSettings $settings,
        private readonly ApiCostGuard $guard,
    ) {}

    /** @param list<array{0: string, 1: string, 2: int}> $calls [provider key, operation, count] */
    public function estimate(array $calls): int
    {
        $total = 0;
        foreach ($calls as [$provider, $operation, $count]) {
            $total += $this->unitCost($provider, $operation) * max(0, $count);
        }

        return $total;
    }

    public function unitCost(string $provider, string $operation): int
    {
        if (str_starts_with($provider, 'fake')) {
            return 0;
        }

        $override = ProviderSetting::query()->where('provider', $provider)->value('options')['unit_costs'][$operation] ?? null;
        if ($override !== null) {
            return (int) $override;
        }

        return (int) (config("visilumo.cost_estimates.operations.{$provider}.{$operation}")
            ?? config('visilumo.cost_estimates.unknown_operation', 50_000));
    }

    /**
     * Must be called inside the DB transaction that creates the scan: the lock row is held
     * until commit, so the new scan's reservation is visible to the next reservation.
     *
     * @throws ScanBudgetUnavailable
     */
    public function assertCanReserve(int $micros): void
    {
        if ($micros <= 0) {
            return;
        }

        if ($this->settings->apiKillSwitchEnabled()) {
            throw new ScanBudgetUnavailable('kill_switch');
        }

        SystemSetting::query()->insertOrIgnore(['key' => self::LOCK_KEY, 'value' => json_encode(null), 'created_at' => now(), 'updated_at' => now()]);
        SystemSetting::query()->where('key', self::LOCK_KEY)->lockForUpdate()->first();

        $budget = $this->settings->dailyApiBudgetMicros();
        if ($budget === null) {
            return;
        }

        if ($this->guard->spentToday() + $this->reservedNow() + $micros > $budget) {
            throw new ScanBudgetUnavailable('daily_budget');
        }
    }

    public function reservedNow(): int
    {
        return (int) Scan::withoutGlobalScopes()
            ->whereIn('status', [ScanStatus::Pending->value, ScanStatus::Running->value])
            ->sum('reserved_cost_micros');
    }

    public function actualCost(Scan $scan): int
    {
        return (int) ApiUsageLog::query()->where('scan_id', $scan->getKey())->sum('cost_micros');
    }
}
