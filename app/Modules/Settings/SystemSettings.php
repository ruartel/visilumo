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
