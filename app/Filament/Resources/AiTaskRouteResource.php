<?php

namespace App\Filament\Resources;

use App\Enums\AiTaskType;
use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\Ai\ManageAiTaskRoutes;
use App\Models\AiTaskRoute;
use App\Modules\Ai\AiModelRouter;
use App\Modules\Ai\AiProviderRegistry;
use App\Modules\Audit\AuditLogger;
use BackedEnum;
use Filament\Actions\EditAction;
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

/** Which provider and model each AI task uses, with token, cost and retry limits. */
class AiTaskRouteResource extends Resource
{
    use SuperAdminAuthorization;

    protected static ?string $model = AiTaskRoute::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'AI';

    protected static ?string $navigationLabel = 'AI task routing';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(3)->components([
            Select::make('task_type')->options(collect(AiTaskType::cases())->mapWithKeys(fn ($t) => [$t->value => $t->value]))->required()->unique(ignoreRecord: true)->disabledOn('edit'),
            Select::make('provider')->options(AiProviderRegistry::options())->required(),
            TextInput::make('model')->required()->maxLength(100),
            Select::make('fallback_provider')->options(AiProviderRegistry::options())->placeholder('none'),
            TextInput::make('fallback_model')->maxLength(100)->helperText('Used only if it fits the cost cap and budgets.'),
            TextInput::make('max_input_tokens')->numeric()->integer()->minValue(100)->maxValue(200000)->required(),
            TextInput::make('max_output_tokens')->numeric()->integer()->minValue(50)->maxValue(32000)->required(),
            TextInput::make('temperature')->numeric()->minValue(0)->maxValue(2)->helperText('Ignored by models that do not accept it.'),
            TextInput::make('timeout_seconds')->numeric()->integer()->minValue(5)->maxValue(300)->required(),
            TextInput::make('max_retries')->numeric()->integer()->minValue(0)->maxValue(3)->required(),
            TextInput::make('max_validation_retries')->numeric()->integer()->minValue(0)->maxValue(2)->required(),
            TextInput::make('max_cost_micros')->label('Max cost per call (micro-USD)')->numeric()->integer()->minValue(0),
            Toggle::make('web_search')->helperText('Grounded answers (extra cost per search).'),
            Toggle::make('is_enabled'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('task_type')->columns([
            TextColumn::make('task_type')->searchable(),
            TextColumn::make('provider')->badge(),
            TextColumn::make('model'),
            TextColumn::make('fallback_model')->placeholder('—'),
            TextColumn::make('max_output_tokens'),
            TextColumn::make('max_cost_micros')->label('Max cost')->formatStateUsing(fn ($s) => $s === null ? 'default' : '$'.number_format($s / 1_000_000, 4)),
            IconColumn::make('web_search')->boolean(),
            IconColumn::make('is_enabled')->boolean(),
        ])->recordActions([
            EditAction::make()->after(function (AiTaskRoute $r) {
                app(AiModelRouter::class)->forget();
                app(AuditLogger::class)->log('admin.ai_route_updated', null, ['task' => $r->task_type, 'provider' => $r->provider, 'model' => $r->model]);
            }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAiTaskRoutes::route('/')];
    }
}
