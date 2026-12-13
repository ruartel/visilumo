<?php

namespace App\Modules\Integrations\Support;

use App\Models\ProviderSetting;

/**
 * Configured unit prices (micro-USD) per provider operation. Prices are never hard-coded:
 * admin overrides (provider_settings.options.unit_costs) win over config/.env values. When no price is
 * configured, a conservative 'unknown_operation' estimate is used so a paid call never looks free.
 */
class ProviderPricing
{
    /** @var array<string, array<string, mixed>|null> */
    private array $options = [];

    public function unitCost(string $provider, string $operation): int
    {
        if (str_starts_with($provider, 'fake') || $provider === 'native') {
            return 0;
        }

        $override = $this->options($provider)['unit_costs'][$operation] ?? null;
        if ($override !== null && $override !== '') {
            return max(0, (int) $override);
        }

        $configured = config("visilumo.cost_estimates.operations.{$provider}.{$operation}");

        return $configured !== null
            ? max(0, (int) $configured)
            : (int) config('visilumo.cost_estimates.unknown_operation', 50_000);
    }

    public function isConfigured(string $provider, string $operation): bool
    {
        return ($this->options($provider)['unit_costs'][$operation] ?? null) !== null
            || config("visilumo.cost_estimates.operations.{$provider}.{$operation}") !== null;
    }

    /** @return array<string, mixed> */
    private function options(string $provider): array
    {
        if (! array_key_exists($provider, $this->options)) {
            $this->options[$provider] = ProviderSetting::query()->where('provider', $provider)->value('options');
        }

        return $this->options[$provider] ?? [];
    }
}
