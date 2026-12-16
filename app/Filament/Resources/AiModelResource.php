<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\Ai\ManageAiModels;
use App\Models\AiModel;
use App\Modules\Ai\AiProviderRegistry;
use App\Modules\Audit\AuditLogger;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * AI models and their prices (micro-USD per 1M tokens). Prices are data: copy them from the provider's
 * official pricing page and set "prices checked at". A paid model is only callable when enabled here,
 * its provider row is enabled and VISILUMO_PAID_APIS_ENABLED=true.
 */
class AiModelResource extends Resource
{
    use SuperAdminAuthorization;

    protected static ?string $model = AiModel::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCpuChip;

    protected static string|UnitEnum|null $navigationGroup = 'AI';

    protected static ?string $navigationLabel = 'AI models & prices';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Select::make('provider')->options(AiProviderRegistry::options())->required(),
            TextInput::make('model')->required()->maxLength(100)->helperText('Exactly as in the provider documentation.'),
            TextInput::make('label')->maxLength(255),
            Select::make('tier')->options(['economy' => 'economy', 'standard' => 'standard', 'advanced' => 'advanced'])->required(),
            TextInput::make('input_micros_per_mtok')->label('Input, micro-USD / 1M tokens')->numeric()->integer()->minValue(0)->required(),
            TextInput::make('cached_input_micros_per_mtok')->label('Cached input, micro-USD / 1M')->numeric()->integer()->minValue(0),
            TextInput::make('output_micros_per_mtok')->label('Output, micro-USD / 1M tokens')->numeric()->integer()->minValue(0)->required(),
            TextInput::make('web_search_micros_per_call')->label('Web search, micro-USD per call')->numeric()->integer()->minValue(0),
            TextInput::make('max_input_tokens')->numeric()->integer()->minValue(0),
            TextInput::make('max_output_tokens')->numeric()->integer()->minValue(0),
            DatePicker::make('prices_checked_at')->label('Prices checked at'),
            Toggle::make('supports_structured_output'),
            Toggle::make('supports_web_search'),
            Toggle::make('supports_temperature'),
            Toggle::make('is_enabled')->helperText('Paid calls to this model are blocked while disabled.'),
            TextInput::make('notes')->maxLength(500)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        $usd = fn ($state) => $state === null ? '—' : '$'.number_format(((int) $state) / 1_000_000, 3);

        return $table->defaultSort('provider')->columns([
            TextColumn::make('provider')->badge()->sortable(),
            TextColumn::make('model')->searchable(),
            TextColumn::make('tier'),
            TextColumn::make('input_micros_per_mtok')->label('Input / 1M')->formatStateUsing($usd),
            TextColumn::make('output_micros_per_mtok')->label('Output / 1M')->formatStateUsing($usd),
            TextColumn::make('web_search_micros_per_call')->label('Search / call')->formatStateUsing($usd),
            TextColumn::make('prices_checked_at')->date()->placeholder('never'),
            IconColumn::make('is_enabled')->boolean(),
        ])->recordActions([
            Action::make('toggle')
                ->label(fn (AiModel $r) => $r->is_enabled ? 'Disable' : 'Enable')
                ->color(fn (AiModel $r) => $r->is_enabled ? 'danger' : 'success')
                ->requiresConfirmation()
                ->action(function (AiModel $r) {
                    $r->update(['is_enabled' => ! $r->is_enabled]);
                    app(AuditLogger::class)->log('admin.ai_model_toggled', null, ['provider' => $r->provider, 'model' => $r->model, 'enabled' => $r->is_enabled]);
                }),
            EditAction::make()->after(fn (AiModel $r) => app(AuditLogger::class)->log('admin.ai_model_updated', null, ['provider' => $r->provider, 'model' => $r->model])),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAiModels::route('/')];
    }
}
