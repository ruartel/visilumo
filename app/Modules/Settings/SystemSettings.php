<?php

namespace App\Modules\Settings;

use App\Models\SystemSetting;
use Illuminate\Support\Facades\Cache;

/**
 * Runtime-editable settings (managed from the admin panel), cached for 5 minutes
 * and invalidated on write. Defaults come from config/visilumo.php.
 */
class SystemSettings
{
    public const API_KILL_SWITCH = 'api.kill_switch';

    public const DAILY_API_BUDGET_MICROS = 'api.daily_budget_micros';

    public const REGISTRATION_OPEN = 'app.registration_open';

    /** Admin-edited overrides of whitelisted config('visilumo.*') keys (scoring, retention, audit, competitors). */
    public const CONFIG_OVERRIDES = 'config.overrides';

    /**
     * Keys the admin panel may override, with their validation bounds [min, max].
     * Anything else is ignored, so a stored value can never change credentials, drivers or security limits.
     */
    public const OVERRIDABLE = [
        'scoring.weights.search' => [0, 100],
        'scoring.weights.profile_completeness' => [0, 100],
        'scoring.weights.website_technical' => [0, 100],
        'scoring.weights.reputation' => [0, 100],
        'scoring.weights.website_performance' => [0, 100],
        'scoring.weights.info_consistency' => [0, 100],
        'scoring.min_coverage' => [0, 100],
        'scoring.max_coverage_gap' => [0, 100],
        'retention.google_places_content_days' => [0, 30],
        'retention.search_results_days' => [1, 3650],
        'retention.website_audit_pages_days' => [1, 3650],
        'retention.provider_requests_days' => [1, 3650],
        'retention.api_usage_logs_days' => [30, 3650],
        'retention.scan_evidence_days' => [30, 3650],
        'competitors.min_relevance' => [0, 100],
        'scans.max_competitor_suggestions' => [0, 20],
        'scans.competitor_audit_pages' => [0, 5],
        'scans.competitor_pagespeed' => [0, 1],
        'website_audit.max_pages' => [1, 50],
        'website_audit.max_link_checks' => [0, 100],
        'cost_control.scan_budget_micros' => [0, 100_000_000],
    ];

    private const CACHE_KEY = 'system_settings.all';

    public function get(string $key, mixed $default = null): mixed
    {
        $all = Cache::remember(self::CACHE_KEY, 300, fn () => SystemSetting::query()->pluck('value', 'key')->all());

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    public function set(string $key, mixed $value): void
    {
        SystemSetting::updateOrCreate(['key' => $key], ['value' => $value]);
        $this->flush();
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /** @return array<string, int> */
    public function configOverrides(): array
    {
        $stored = (array) $this->get(self::CONFIG_OVERRIDES, []);
        $out = [];
        foreach (self::OVERRIDABLE as $key => [$min, $max]) {
            if (array_key_exists($key, $stored) && is_numeric($stored[$key])) {
                $out[$key] = max($min, min($max, (int) $stored[$key]));
            }
        }

        return $out;
    }

    /** @param array<string, mixed> $values */
    public function setConfigOverrides(array $values): void
    {
        $clean = [];
        foreach (self::OVERRIDABLE as $key => [$min, $max]) {
            if (array_key_exists($key, $values) && $values[$key] !== null && $values[$key] !== '' && is_numeric($values[$key])) {
                $clean[$key] = max($min, min($max, (int) $values[$key]));
            }
        }
        $this->set(self::CONFIG_OVERRIDES, $clean);
        $this->applyConfigOverrides();
    }

    /**
     * Applies the overrides to the running config. Called at boot and before each scan step (long-running
     * workers pick up changes without a restart). Never fails the request: before migrations run, or if the
     * database is unreachable, the file config stays in effect.
     */
    public function applyConfigOverrides(): void
    {
        try {
            foreach ($this->configOverrides() as $key => $value) {
                config(['visilumo.'.$key => str_ends_with($key, 'competitor_pagespeed') ? (bool) $value : $value]);
            }
        } catch (\Throwable) {
            // Settings table not available yet.
        }
    }

    public function apiKillSwitchEnabled(): bool
    {
        return (bool) $this->get(self::API_KILL_SWITCH, config('visilumo.cost_control.kill_switch', false));
    }

    public function dailyApiBudgetMicros(): ?int
    {
        $value = $this->get(self::DAILY_API_BUDGET_MICROS, config('visilumo.cost_control.daily_budget_micros'));

        return $value === null ? null : (int) $value;
    }
}
