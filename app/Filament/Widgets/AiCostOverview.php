<?php

namespace App\Filament\Widgets;

use App\Models\AiExecution;
use App\Models\GeoRun;
use App\Modules\Ai\AiSettings;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/** AI spend and health at a glance. */
class AiCostOverview extends StatsOverviewWidget
{
    protected function getStats(): array
    {
        $settings = app(AiSettings::class);
        $usd = fn (int $micros) => '$'.number_format($micros / 1_000_000, 2);
        $today = (int) AiExecution::query()->where('created_at', '>=', now()->startOfDay())->sum('cost_micros');
        $month = (int) AiExecution::query()->where('created_at', '>=', now()->startOfMonth())->sum('cost_micros');
        $calls = AiExecution::query()->where('created_at', '>=', now()->startOfDay())->count();
        $failed = AiExecution::query()->where('created_at', '>=', now()->startOfDay())->whereIn('status', ['failed', 'invalid', 'blocked'])->count();
        $byProvider = AiExecution::query()->where('created_at', '>=', now()->startOfMonth())->selectRaw('provider, SUM(cost_micros) as c')->groupBy('provider')->pluck('c', 'provider')
            ->map(fn ($c, $p) => $p.' '.$usd((int) $c))->implode(' · ');

        return [
            Stat::make('AI cost today', $usd($today))->description($settings->dailyBudgetMicros() === null ? 'No AI daily cap' : 'Cap '.$usd($settings->dailyBudgetMicros())),
            Stat::make('AI cost this month', $usd($month))->description($byProvider ?: 'No AI spend yet'),
            Stat::make('AI calls today', $calls)->description($failed.' failed / invalid / blocked'),
            Stat::make('Active GEO runs', GeoRun::query()->whereIn('status', ['pending', 'running'])->count()),
            Stat::make('AI kill switch', $settings->killSwitchEnabled() ? 'ACTIVE' : 'off')->color($settings->killSwitchEnabled() ? 'danger' : 'success'),
        ];
    }
}
