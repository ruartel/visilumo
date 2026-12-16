<?php

namespace App\Filament\Widgets;

use App\Enums\ScanStatus;
use App\Models\ApiBudget;
use App\Models\Business;
use App\Models\Organization;
use App\Models\Scan;
use App\Models\User;
use App\Modules\Integrations\Support\ApiCostGuard;
use App\Modules\Settings\SystemSettings;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PlatformOverview extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $settings = app(SystemSettings::class);
        $spent = app(ApiCostGuard::class)->spentToday();
        $budget = $settings->dailyApiBudgetMicros();

        return [
            Stat::make('Users', User::query()->count()),
            Stat::make('Organizations', Organization::query()->count()),
            Stat::make('Businesses', Business::query()->count()),
            Stat::make('API cost today', '$'.number_format($spent / 1_000_000, 2))
                ->description($budget === null ? 'No global cap' : 'Budget $'.number_format($budget / 1_000_000, 2)),
            Stat::make('Active scans', Scan::query()->whereIn('status', ScanStatus::activeValues())->count())
                ->description('Reserved now $'.number_format(ApiBudget::query()->where('scope', 'global')->where('period', 'daily')->where('period_key', now()->toDateString())->value('reserved_micros') / 1_000_000, 2)),
            Stat::make('Failed scans today', Scan::query()->where('status', ScanStatus::Failed->value)->where('updated_at', '>=', now()->startOfDay())->count()),
            Stat::make('API kill switch', $settings->apiKillSwitchEnabled() ? 'ACTIVE' : 'off')
                ->color($settings->apiKillSwitchEnabled() ? 'danger' : 'success'),
        ];
    }
}
