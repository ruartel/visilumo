<?php

namespace App\Modules\Ai;

use App\Modules\Settings\SystemSettings;

/**
 * Runtime AI settings (admin panel), falling back to config('visilumo.ai'). Stored in system_settings
 * under "ai.*" keys, so an operator can stop AI work, disable expensive features or change budgets
 * without a deploy.
 */
class AiSettings
{
    public const KILL_SWITCH = 'ai.kill_switch';

    public const FEATURES = 'ai.features';

    public const BUDGETS = 'ai.budgets';

    public const REUSE_DAYS = 'ai.reuse_days';

    public const GEO = 'ai.geo';

    /** Budget keys an admin may edit (micro-USD, NULL = no cap). */
    public const BUDGET_KEYS = ['daily_micros', 'monthly_micros', 'business_monthly_micros', 'default_max_cost_per_call_micros'];

    public function __construct(private readonly SystemSettings $settings) {}

    public function killSwitchEnabled(): bool
    {
        return (bool) $this->settings->get(self::KILL_SWITCH, config('visilumo.ai.kill_switch', false));
    }

    public function featureEnabled(string $feature): bool
    {
        $stored = (array) $this->settings->get(self::FEATURES, []);

        return (bool) ($stored[$feature] ?? config('visilumo.ai.features.'.$feature, false));
    }

    /** @return array<string, bool> */
    public function features(): array
    {
        $out = [];
        foreach (array_keys((array) config('visilumo.ai.features', [])) as $feature) {
            $out[$feature] = $this->featureEnabled($feature);
        }

        return $out;
    }

    public function dailyBudgetMicros(): ?int
    {
        return $this->budget('daily_micros');
    }

    public function monthlyBudgetMicros(): ?int
    {
        return $this->budget('monthly_micros');
    }

    public function businessMonthlyBudgetMicros(): ?int
    {
        return $this->budget('business_monthly_micros');
    }

    public function maxCostPerCallMicros(): int
    {
        return (int) ($this->budget('default_max_cost_per_call_micros') ?? 50_000);
    }

    public function taskDailyBudgetMicros(string $task): ?int
    {
        $value = config('visilumo.ai.budgets.task_daily_micros.'.$task);

        return $value === null ? null : (int) $value;
    }

    public function reuseDays(): int
    {
        return (int) $this->settings->get(self::REUSE_DAYS, config('visilumo.ai.reuse_days', 30));
    }

    /** @return list<string> GEO providers allowed platform-wide. */
    public function geoProviders(): array
    {
        $stored = (array) $this->settings->get(self::GEO, []);

        return array_values(array_filter((array) ($stored['providers'] ?? config('visilumo.ai.geo.providers', ['fake'])), 'is_string'));
    }

    public function geoModel(string $provider): ?string
    {
        $stored = (array) $this->settings->get(self::GEO, []);
        $model = ((array) ($stored['models'] ?? []))[$provider] ?? config('visilumo.ai.geo.models.'.$provider);

        return is_string($model) && $model !== '' ? $model : null;
    }

    public function geoWebSearch(): bool
    {
        $stored = (array) $this->settings->get(self::GEO, []);

        return (bool) ($stored['web_search'] ?? config('visilumo.ai.geo.web_search', true));
    }

    public function geoSamplesPerQuery(): int
    {
        $stored = (array) $this->settings->get(self::GEO, []);

        return max(1, min(5, (int) ($stored['samples_per_query'] ?? config('visilumo.ai.geo.samples_per_query', 2))));
    }

    /** @param array<string, mixed> $values */
    public function update(array $values): void
    {
        if (array_key_exists('kill_switch', $values)) {
            $this->settings->set(self::KILL_SWITCH, (bool) $values['kill_switch']);
        }
        if (isset($values['features']) && is_array($values['features'])) {
            $clean = [];
            foreach (array_keys((array) config('visilumo.ai.features', [])) as $feature) {
                if (array_key_exists($feature, $values['features'])) {
                    $clean[$feature] = (bool) $values['features'][$feature];
                }
            }
            $this->settings->set(self::FEATURES, $clean);
        }
        if (isset($values['budgets']) && is_array($values['budgets'])) {
            $clean = [];
            foreach (self::BUDGET_KEYS as $key) {
                if (array_key_exists($key, $values['budgets'])) {
                    $v = $values['budgets'][$key];
                    $clean[$key] = ($v === null || $v === '') ? null : max(0, min(1_000_000_000, (int) $v));
                }
            }
            $this->settings->set(self::BUDGETS, $clean);
        }
        if (array_key_exists('reuse_days', $values)) {
            $this->settings->set(self::REUSE_DAYS, max(0, min(365, (int) $values['reuse_days'])));
        }
        if (isset($values['geo']) && is_array($values['geo'])) {
            $providers = array_values(array_intersect((array) ($values['geo']['providers'] ?? []), AiProviderRegistry::KEYS));
            $this->settings->set(self::GEO, [
                'providers' => $providers ?: ['fake'],
                'samples_per_query' => max(1, min(5, (int) ($values['geo']['samples_per_query'] ?? 2))),
                'web_search' => (bool) ($values['geo']['web_search'] ?? true),
                'models' => array_filter(array_intersect_key(array_map(fn ($m) => is_string($m) ? mb_substr(trim($m), 0, 100) : null, (array) ($values['geo']['models'] ?? [])), array_flip(AiProviderRegistry::KEYS))),
            ]);
        }
    }

    private function budget(string $key): ?int
    {
        $stored = (array) $this->settings->get(self::BUDGETS, []);
        $value = array_key_exists($key, $stored) ? $stored[$key] : config('visilumo.ai.budgets.'.$key);

        return $value === null ? null : (int) $value;
    }
}
