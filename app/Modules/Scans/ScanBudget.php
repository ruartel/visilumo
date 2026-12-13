<?php

namespace App\Modules\Scans;

use App\Models\Organization;
use App\Modules\Integrations\Budget\ApiBudgetService;
use App\Modules\Integrations\Support\ProviderPricing;
use App\Modules\Scans\Exceptions\ScanBudgetUnavailable;
use App\Modules\Settings\SystemSettings;

/**
 * Admission control for scans: estimates the cost of a scan's planned provider calls and refuses to start
 * when it cannot fit in the current budgets. Every individual paid call still reserves atomically through
 * ApiBudgetService, so concurrent scans can never jointly overspend; they may only end partially completed.
 */
class ScanBudget
{
    public function __construct(
        private readonly SystemSettings $settings,
        private readonly ApiBudgetService $budgets,
        private readonly ProviderPricing $pricing,
    ) {}

    /** @param list<array{0: string, 1: string, 2: int}> $calls [provider key, operation, count] */
    public function estimate(array $calls): int
    {
        $total = 0;
        foreach ($calls as [$provider, $operation, $count]) {
            $total += $this->pricing->unitCost($provider, $operation) * max(0, $count);
        }

        return $total;
    }

    /** @throws ScanBudgetUnavailable */
    public function assertCanStart(int $micros, Organization $organization): void
    {
        if ($micros <= 0) {
            return;
        }

        if ($this->settings->apiKillSwitchEnabled()) {
            throw new ScanBudgetUnavailable('kill_switch');
        }

        if (! $this->budgets->canAfford($micros, $organization)) {
            throw new ScanBudgetUnavailable('budget');
        }
    }
}
