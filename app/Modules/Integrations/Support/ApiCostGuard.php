<?php

namespace App\Modules\Integrations\Support;

use App\Models\ApiUsageLog;
use App\Models\ProviderSetting;
use App\Modules\Integrations\Exceptions\ApiCallBlocked;
use App\Modules\Settings\SystemSettings;

/**
 * Must be called by every real (paid) provider immediately before an outbound request
 * (ProviderHttpClient does it). Budget limits are enforced atomically by ApiBudgetService.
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

        if (! config('visilumo.paid_apis_enabled')) {
            throw ApiCallBlocked::paidApisDisabled();
        }

        // Paid providers must be explicitly enabled in the admin panel (no row = disabled).
        $setting = ProviderSetting::query()->where('provider', $provider)->first();
        if (! $setting || ! $setting->is_enabled) {
            throw ApiCallBlocked::providerDisabled($provider);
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
