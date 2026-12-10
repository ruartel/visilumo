<?php

namespace App\Filament\Resources;

use App\Enums\ApiProviderKey;
use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\ProviderSettingResource\Pages;
use App\Models\ProviderSetting;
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

/**
 * Provider enablement, budgets and credentials. Credentials are write-only in the UI:
 * the stored value is encrypted at rest and is never sent back to the browser.
 */
class ProviderSettingResource extends Resource
{
    use SuperAdminAuthorization;

    protected static ?string $model = ProviderSetting::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedKey;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'API providers';

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('provider')
                ->options(collect(ApiProviderKey::cases())->mapWithKeys(fn ($p) => [$p->value => $p->name]))
                ->required()->unique(ignoreRecord: true)->disabledOn('edit'),
            Toggle::make('is_enabled')->helperText('Disabled providers are blocked before any outbound call.'),
            TextInput::make('daily_budget_usd')
                ->label('Daily budget (USD)')
                ->numeric()->minValue(0)
                ->helperText('Empty = only the global daily budget applies.')
                ->afterStateHydrated(fn (TextInput $component, ?ProviderSetting $record) => $component->state(
                    $record?->daily_budget_micros !== null ? $record->daily_budget_micros / 1_000_000 : null
                ))
                ->dehydrated(true),
            TextInput::make('new_api_key')
                ->label('API key (write-only)')
                ->password()
                ->autocomplete('new-password')
                ->helperText(fn (?ProviderSetting $record) => $record?->credentials ? 'A key is stored. Leave empty to keep it.' : 'No key stored.')
                ->dehydrated(true),
        ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function applyCredentialInput(array $data, ?ProviderSetting $record): array
    {
        $budget = $data['daily_budget_usd'] ?? null;
        $data['daily_budget_micros'] = ($budget === null || $budget === '') ? null : (int) round(((float) $budget) * 1_000_000);
        unset($data['daily_budget_usd']);

        if (! empty($data['new_api_key'])) {
            $data['credentials'] = array_merge($record?->credentials ?? [], ['api_key' => $data['new_api_key']]);
        }
        unset($data['new_api_key']);

        return $data;
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('provider')->badge(),
            IconColumn::make('is_enabled')->boolean(),
            TextColumn::make('daily_budget_micros')->label('Daily budget')
                ->formatStateUsing(fn ($state) => $state === null ? 'global' : '$'.number_format($state / 1_000_000, 2)),
            IconColumn::make('has_credentials')->boolean()->state(fn (ProviderSetting $r) => ! empty($r->credentials))->label('Key stored'),
            TextColumn::make('updated_at')->dateTime(),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProviderSettings::route('/'),
            'create' => Pages\CreateProviderSetting::route('/create'),
            'edit' => Pages\EditProviderSetting::route('/{record}/edit'),
        ];
    }
}
