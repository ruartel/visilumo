<?php

namespace App\Filament\Widgets;

use App\Models\Business;
use App\Models\Organization;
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
            Stat::make('API kill switch', $settings->apiKillSwitchEnabled() ? 'ACTIVE' : 'off')
                ->color($settings->apiKillSwitchEnabled() ? 'danger' : 'success'),
        ];
    }
}
