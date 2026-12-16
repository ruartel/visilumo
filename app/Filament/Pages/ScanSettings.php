<?php

namespace App\Filament\Pages;

use App\Modules\Audit\AuditLogger;
use App\Modules\Settings\SystemSettings;
use BackedEnum;
use Filament\Actions\Action;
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
use UnitEnum;

/**
 * Runtime settings for scoring, audit limits, competitor discovery and retention. Values are stored in
 * SystemSettings (whitelisted keys, clamped to safe bounds) and override config/visilumo.php.
 * Changing scoring weights does not change the model version: bump scoring.version in config for that.
 */
class ScanSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Scan settings';

    protected static ?string $title = 'Scan settings';

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return auth()->user()?->is_super_admin === true;
    }

    public function mount(): void
    {
        $values = [];
        foreach (array_keys(SystemSettings::OVERRIDABLE) as $key) {
            $values[self::field($key)] = config('visilumo.'.$key);
        }
        $this->form->fill($values);
    }

    private static function field(string $key): string
    {
        return str_replace('.', '__', $key);
    }

    private static function number(string $key, string $label, ?string $help = null): TextInput
    {
        [$min, $max] = SystemSettings::OVERRIDABLE[$key];

        return TextInput::make(self::field($key))->label($label)->numeric()->integer()->minValue($min)->maxValue($max)->required()->helperText($help);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->statePath('data')->components([
            Section::make('Visilumo Score weights')->columns(3)
                ->description('Percent of the overall score. Missing categories are excluded, not scored 0. See docs/SCORING.md.')
                ->schema([
                    self::number('scoring.weights.search', 'Search visibility'),
                    self::number('scoring.weights.profile_completeness', 'Profile completeness'),
                    self::number('scoring.weights.website_technical', 'Website health'),
                    self::number('scoring.weights.reputation', 'Reputation'),
                    self::number('scoring.weights.website_performance', 'Website speed'),
                    self::number('scoring.weights.info_consistency', 'Information consistency'),
                    self::number('scoring.min_coverage', 'Minimum coverage (%)', 'Below this the score is shown as provisional.'),
                    self::number('scoring.max_coverage_gap', 'Max coverage gap for comparisons (%)'),
                ]),
            Section::make('Website audit')->columns(3)->schema([
                self::number('website_audit.max_pages', 'Hard cap: pages per audit', 'The plan limit applies below this.'),
                self::number('website_audit.max_link_checks', 'Hard cap: link checks per audit'),
            ]),
            Section::make('Competitors')->columns(3)->schema([
                self::number('competitors.min_relevance', 'Minimum relevance (0-100)'),
                self::number('scans.max_competitor_suggestions', 'Suggestions per scan'),
                self::number('scans.competitor_audit_pages', 'Pages audited per competitor'),
                Toggle::make(self::field('scans.competitor_pagespeed'))->label('PageSpeed for competitors (one request per competitor and strategy)'),
            ]),
            Section::make('Cost')->columns(3)->schema([
                self::number('cost_control.scan_budget_micros', 'Budget per scan (micro-USD)'),
            ]),
            Section::make('Data retention (days)')->columns(3)
                ->description('See docs/DATA_RETENTION.md. Google Places content: at most 30 days; 0 = do not keep.')
                ->schema([
                    self::number('retention.google_places_content_days', 'Google Places content'),
                    self::number('retention.search_results_days', 'Raw search results'),
                    self::number('retention.website_audit_pages_days', 'Audited page details'),
                    self::number('retention.provider_requests_days', 'Provider requests and cached responses'),
                    self::number('retention.api_usage_logs_days', 'API usage logs'),
                    self::number('retention.scan_evidence_days', 'Scan evidence'),
                ]),
        ]);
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

        $values = [];
        foreach (array_keys(SystemSettings::OVERRIDABLE) as $key) {
            $value = $state[self::field($key)] ?? null;
            $values[$key] = is_bool($value) ? (int) $value : $value;
        }
        app(SystemSettings::class)->setConfigOverrides($values);
        app(AuditLogger::class)->log('admin.scan_settings_changed', null, ['keys' => array_keys(array_filter($values, fn ($v) => $v !== null))]);

        Notification::make()->title('Settings saved. Workers pick them up before their next scan step.')->success()->send();
    }
}
