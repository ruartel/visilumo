<?php

namespace App\Filament\Pages;

use App\Filament\Support\AiModelOptions;
use App\Modules\Ai\AiProviderRegistry;
use App\Modules\Ai\AiSettings;
use App\Modules\Audit\AuditLogger;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * AI kill switch, feature switches, AI budgets, reuse window and GEO settings. Stored in system settings
 * (AiSettings) and applied immediately. Paid providers additionally need VISILUMO_PAID_APIS_ENABLED=true,
 * an enabled provider row (API providers) and an enabled model (AI models & prices).
 */
class AiSettingsPage extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'AI';

    protected static ?string $navigationLabel = 'AI settings';

    protected static ?string $title = 'AI settings';

    protected static ?string $slug = 'ai-settings';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->is_super_admin === true;
    }

    public function mount(): void
    {
        $s = app(AiSettings::class);
        $usd = fn (?int $micros) => $micros === null ? null : $micros / 1_000_000;
        $models = [];
        foreach (AiProviderRegistry::KEYS as $p) {
            $models['model_'.$p] = $s->geoModel($p);
        }
        $this->form->fill([
            'kill_switch' => $s->killSwitchEnabled(),
            'features' => $s->features(),
            'daily_usd' => $usd($s->dailyBudgetMicros()),
            'monthly_usd' => $usd($s->monthlyBudgetMicros()),
            'business_monthly_usd' => $usd($s->businessMonthlyBudgetMicros()),
            'max_call_usd' => $usd($s->maxCostPerCallMicros()),
            'reuse_days' => $s->reuseDays(),
            'geo_providers' => $s->geoProviders(),
            'geo_samples' => $s->geoSamplesPerQuery(),
            'geo_web_search' => $s->geoWebSearch(),
        ] + $models);
    }

    public function form(Schema $schema): Schema
    {
        $usdField = fn (string $name, string $label, ?string $help = null) => TextInput::make($name)->label($label)->numeric()->minValue(0)->maxValue(1000)->helperText($help ?? 'Empty = no cap.');
        $models = array_map(fn ($p) => self::geoModelSelect($p), AiProviderRegistry::KEYS);

        return $schema->statePath('data')->components([
            Section::make('Emergency stop')->schema([
                Toggle::make('kill_switch')->label('AI kill switch')->helperText('Blocks every AI call immediately (all providers, all customers).'),
            ]),
            Section::make('Features')->columns(3)->schema([
                Toggle::make('features.intelligence')->label('AI business intelligence'),
                Toggle::make('features.geo')->label('GEO monitoring'),
                Toggle::make('features.advisor')->label('AI advisor'),
                Toggle::make('features.content')->label('Content studio'),
                Toggle::make('features.auto_after_scan')->label('Automatic report after each scan')->helperText('Consumes customer quota and AI budget.'),
            ]),
            Section::make('AI budgets (USD)')->columns(4)->description('On top of the shared API budgets. Reserved atomically before each call.')->schema([
                $usdField('daily_usd', 'Daily, all AI'),
                $usdField('monthly_usd', 'Monthly, all AI'),
                $usdField('business_monthly_usd', 'Monthly per business'),
                $usdField('max_call_usd', 'Max per call', 'Used when a route has no own cap.'),
                TextInput::make('reuse_days')->label('Reuse identical results (days)')->numeric()->integer()->minValue(0)->maxValue(365)->required(),
            ]),
            Section::make('GEO monitoring')->columns(3)->schema([
                CheckboxList::make('geo_providers')->options(AiProviderRegistry::options())->helperText('Paid providers also need an enabled model and provider row.'),
                TextInput::make('geo_samples')->label('Samples per question (platform max)')->numeric()->integer()->minValue(1)->maxValue(5)->required(),
                Toggle::make('geo_web_search')->label('Grounded answers (web search)'),
                ...$models,
            ]),
        ]);
    }

    /** Left empty, the provider's default from config is used. */
    private static function geoModelSelect(string $provider): Select
    {
        $saved = fn (): ?string => app(AiSettings::class)->geoModel($provider);

        return Select::make('model_'.$provider)
            ->label("GEO model: {$provider}")
            ->options(fn (): array => AiModelOptions::options($provider, $saved()))
            ->disableOptionWhen(fn (string $value): bool => ! AiModelOptions::isSelectable($provider, $value, $saved()))
            ->placeholder('Default ('.config('visilumo.ai.geo.models.'.$provider, 'none').')')
            ->helperText(fn (): ?Htmlable => AiModelOptions::help($provider));
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([Actions::make([Action::make('save')->label('Save')->submit('save')])]),
        ]);
    }

    public function save(): void
    {
        abort_unless(self::canAccess(), 403);
        $state = $this->form->getState();
        $micros = fn ($usd) => ($usd === null || $usd === '') ? null : (int) round(((float) $usd) * 1_000_000);
        $models = [];
        foreach (AiProviderRegistry::KEYS as $p) {
            $models[$p] = $state['model_'.$p] ?? null;
        }

        app(AiSettings::class)->update([
            'kill_switch' => (bool) ($state['kill_switch'] ?? false),
            'features' => (array) ($state['features'] ?? []),
            'budgets' => [
                'daily_micros' => $micros($state['daily_usd'] ?? null),
                'monthly_micros' => $micros($state['monthly_usd'] ?? null),
                'business_monthly_micros' => $micros($state['business_monthly_usd'] ?? null),
                'default_max_cost_per_call_micros' => $micros($state['max_call_usd'] ?? null),
            ],
            'reuse_days' => (int) ($state['reuse_days'] ?? 30),
            'geo' => [
                'providers' => (array) ($state['geo_providers'] ?? []),
                'samples_per_query' => (int) ($state['geo_samples'] ?? 2),
                'web_search' => (bool) ($state['geo_web_search'] ?? true),
                'models' => $models,
            ],
        ]);
        app(AuditLogger::class)->log('admin.ai_settings_changed', null, ['kill_switch' => (bool) ($state['kill_switch'] ?? false)]);

        Notification::make()->title('AI settings saved. They apply to the next AI request.')->success()->send();
    }
}
