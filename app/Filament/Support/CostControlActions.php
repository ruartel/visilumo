<?php

namespace App\Filament\Support;

use App\Modules\Audit\AuditLogger;
use App\Modules\Integrations\Budget\ApiBudgetService;
use App\Modules\Settings\SystemSettings;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;

class CostControlActions
{
    /** @return list<Action> */
    public static function make(): array
    {
        $settings = app(SystemSettings::class);

        return [
            Action::make('toggleKillSwitch')
                ->label(fn () => app(SystemSettings::class)->apiKillSwitchEnabled() ? 'Deactivate API kill switch' : 'Activate API kill switch')
                ->color(fn () => app(SystemSettings::class)->apiKillSwitchEnabled() ? 'success' : 'danger')
                ->requiresConfirmation()
                ->action(function () use ($settings) {
                    $enabled = ! $settings->apiKillSwitchEnabled();
                    $settings->set(SystemSettings::API_KILL_SWITCH, $enabled);
                    app(AuditLogger::class)->log('admin.api_kill_switch', null, ['enabled' => $enabled]);
                    Notification::make()->title($enabled ? 'All paid API calls are now blocked.' : 'API calls re-enabled.')->success()->send();
                }),
            Action::make('setDailyBudget')
                ->label('Global daily budget')
                ->fillForm(fn () => ['budget_usd' => ($b = $settings->dailyApiBudgetMicros()) === null ? null : $b / 1_000_000])
                ->schema([
                    TextInput::make('budget_usd')->label('Daily budget (USD), empty = no cap')->numeric()->minValue(0),
                ])
                ->action(function (array $data) use ($settings) {
                    $micros = ($data['budget_usd'] ?? '') === '' || $data['budget_usd'] === null ? null : (int) round(((float) $data['budget_usd']) * 1_000_000);
                    $settings->set(SystemSettings::DAILY_API_BUDGET_MICROS, $micros);
                    app(AuditLogger::class)->log('admin.daily_budget_changed', null, ['micros' => $micros]);
                    Notification::make()->title('Daily budget saved.')->success()->send();
                }),
            Action::make('setMonthlyBudget')
                ->label('Global monthly budget')
                ->fillForm(fn () => ['budget_usd' => ($b = app(ApiBudgetService::class)->monthlyBudgetMicros()) === null ? null : $b / 1_000_000])
                ->schema([
                    TextInput::make('budget_usd')->label('Monthly budget (USD), empty = no cap')->numeric()->minValue(0),
                ])
                ->action(function (array $data) use ($settings) {
                    $micros = ($data['budget_usd'] ?? '') === '' || $data['budget_usd'] === null ? null : (int) round(((float) $data['budget_usd']) * 1_000_000);
                    $settings->set(ApiBudgetService::MONTHLY_BUDGET_KEY, $micros);
                    app(AuditLogger::class)->log('admin.monthly_budget_changed', null, ['micros' => $micros]);
                    Notification::make()->title('Monthly budget saved.')->success()->send();
                }),
        ];
    }
}
