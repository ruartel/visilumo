<?php

namespace App\Filament\Resources;

use App\Enums\AiTaskType;
use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\Ai\ManageAiTaskRoutes;
use App\Models\AiModel;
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
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\HtmlString;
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
            self::providerSelect('provider', 'model')->required(),
            self::modelSelect('model', 'provider')->required(),
            self::providerSelect('fallback_provider', 'fallback_model')->placeholder('none'),
            self::modelSelect('fallback_model', 'fallback_provider')
                ->required(fn (Get $get): bool => filled($get('fallback_provider')))
                ->helperText(fn (Get $get): Htmlable|string => self::modelHelp($get('fallback_provider')) ?? 'Used only if it fits the cost cap and budgets.'),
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

    /** Changing the provider replaces the model: the only usable one is selected, otherwise the admin picks. */
    private static function providerSelect(string $name, string $modelField): Select
    {
        return Select::make($name)
            ->options(AiProviderRegistry::options())
            ->live()
            ->afterStateUpdated(function (Set $set, ?string $state) use ($modelField): void {
                $usable = self::models($state)->filter(fn (AiModel $m): bool => self::isUsable($m));
                $set($modelField, $usable->count() === 1 ? $usable->first()->model : null);
            });
    }

    /**
     * Models of the selected provider. Disabled models are listed but cannot be chosen, because calls to them
     * are blocked. The route's saved model always stays valid, so its other limits can still be edited.
     */
    private static function modelSelect(string $name, string $providerField): Select
    {
        $saved = fn (Get $get, ?AiTaskRoute $record): ?string => $record && $record->{$providerField} === $get($providerField)
            ? $record->{$name}
            : null;

        return Select::make($name)
            ->options(function (Get $get, ?AiTaskRoute $record) use ($providerField, $saved): array {
                $options = self::models($get($providerField))
                    ->mapWithKeys(fn (AiModel $m): array => [$m->model => self::isUsable($m) ? $m->model : $m->model.' (disabled)'])
                    ->all();
                $current = $saved($get, $record);

                return filled($current) ? $options + [$current => $current.' (not in AI models & prices)'] : $options;
            })
            ->disableOptionWhen(fn (string $value, Get $get, ?AiTaskRoute $record): bool => $value !== $saved($get, $record)
                && ! self::models($get($providerField))->contains(fn (AiModel $m): bool => $m->model === $value && self::isUsable($m)))
            ->disabled(fn (Get $get): bool => blank($get($providerField)))
            ->dehydrated()
            ->placeholder(fn (Get $get): string => blank($get($providerField)) ? 'Choose a provider first' : 'Choose a model')
            ->helperText(fn (Get $get): ?Htmlable => self::modelHelp($get($providerField)));
    }

    private static function modelHelp(?string $provider): ?Htmlable
    {
        $models = self::models($provider);
        if (blank($provider) || $models->every(fn (AiModel $m): bool => self::isUsable($m)) && $models->isNotEmpty()) {
            return null;
        }

        $message = match (true) {
            $models->isEmpty() => 'No models are listed for this provider. Add one in',
            $models->contains(fn (AiModel $m): bool => self::isUsable($m)) => 'Disabled models cannot be chosen. Enable them in',
            default => 'All models of this provider are disabled. Check the price and enable one in',
        };

        return new HtmlString(e($message).' <a style="text-decoration: underline" href="'.e(AiModelResource::getUrl()).'">AI models &amp; prices</a>.');
    }

    /** The fake provider is free and never blocked, so its models are usable even when disabled. */
    private static function isUsable(AiModel $model): bool
    {
        return $model->is_enabled || ! app(AiProviderRegistry::class)->isPaid($model->provider);
    }

    /** @return Collection<int, AiModel> */
    private static function models(?string $provider): Collection
    {
        return blank($provider)
            ? new Collection
            : AiModel::query()->where('provider', $provider)->orderBy('model')->get();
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
