<?php

namespace App\Modules\Integrations\Support;

use App\Models\ApiUsageLog;
use App\Models\ProviderSetting;
use App\Modules\Integrations\Exceptions\ApiCallBlocked;
use App\Modules\Settings\SystemSettings;

/**
 * Must be called by every real (paid) provider immediately before an outbound request.
 * Fake providers do not call it because they cost nothing, but they still record usage.
 */
class ApiCostGuard
{
    public function __construct(private readonly SystemSettings $settings) {}

    /** @throws ApiCallBlocked */
    public function ensureAllowed(string $provider): void
    {
        if ($this->settings->apiKillSwitchEnabled()) {
            throw ApiCallBlocked::killSwitch();
        }

        $setting = ProviderSetting::query()->where('provider', $provider)->first();

        if ($setting && ! $setting->is_enabled) {
            throw ApiCallBlocked::providerDisabled($provider);
        }

        if ($setting?->daily_budget_micros !== null && $this->spentToday($provider) >= $setting->daily_budget_micros) {
            throw ApiCallBlocked::budgetExceeded($provider);
        }

        $global = $this->settings->dailyApiBudgetMicros();
        if ($global !== null && $this->spentToday() >= $global) {
            throw ApiCallBlocked::budgetExceeded('all');
        }
    }

    public function spentToday(?string $provider = null): int
    {
        return (int) ApiUsageLog::query()
            ->when($provider, fn ($q) => $q->where('provider', $provider))
            ->where('created_at', '>=', now()->startOfDay())
            ->sum('cost_micros');
    }
}
