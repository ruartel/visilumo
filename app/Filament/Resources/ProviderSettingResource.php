<?php

namespace App\Filament\Resources;

use App\Enums\ApiProviderKey;
use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\ProviderSettingResource\Pages;
use App\Models\ProviderSetting;
use App\Modules\Audit\AuditLogger;
use App\Modules\Integrations\Support\ProviderCredentials;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\KeyValue;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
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
                ->helperText(fn (?ProviderSetting $record) => ! empty($record?->credentials['api_key']) ? 'A key is stored. Leave empty to keep it.' : 'No key stored. (Google Places, PageSpeed)')
                ->dehydrated(true),
            TextInput::make('new_login')
                ->label('Login (write-only)')
                ->autocomplete('off')
                ->helperText(fn (?ProviderSetting $record) => ! empty($record?->credentials['login']) ? 'A login is stored. Leave empty to keep it.' : 'DataForSEO API login.')
                ->dehydrated(true),
            TextInput::make('new_password')
                ->label('Password (write-only)')
                ->password()
                ->autocomplete('new-password')
                ->helperText(fn (?ProviderSetting $record) => ! empty($record?->credentials['password']) ? 'A password is stored. Leave empty to keep it.' : 'DataForSEO API password.')
                ->dehydrated(true),
            KeyValue::make('unit_costs')
                ->label('Prices per operation (micro-USD, 1 USD = 1,000,000)')
                ->keyLabel('Operation (e.g. search.query, business.get, business.find, performance.audit)')
                ->valueLabel('Micro-USD per call')
                ->helperText('Used to reserve budget before each call. Take them from your provider contract. Empty = config/.env value, or the conservative unknown-operation estimate.')
                ->afterStateHydrated(fn (KeyValue $component, ?ProviderSetting $record) => $component->state($record?->options['unit_costs'] ?? []))
                ->dehydrated(true)
                ->columnSpanFull(),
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

        $credentials = $record?->credentials ?? [];
        foreach (['new_api_key' => 'api_key', 'new_login' => 'login', 'new_password' => 'password'] as $input => $key) {
            $value = ProviderCredentials::clean($data[$input] ?? null);
            if ($value !== '') {
                $credentials[$key] = $value;
            }
            unset($data[$input]);
        }
        if ($credentials !== ($record?->credentials ?? [])) {
            $data['credentials'] = $credentials;
            app(AuditLogger::class)->log('admin.provider_credentials_changed', $record, ['provider' => $data['provider'] ?? $record?->provider]);
        }

        $costs = [];
        foreach ((array) ($data['unit_costs'] ?? []) as $operation => $micros) {
            if (preg_match('/^[a-z_]+\.[a-z_]+$/', (string) $operation) && is_numeric($micros) && $micros >= 0) {
                $costs[$operation] = (int) $micros;
            }
        }
        unset($data['unit_costs']);
        $data['options'] = array_merge($record?->options ?? [], ['unit_costs' => $costs]);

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
        ])->recordActions([
            Action::make('toggle')
                ->label(fn (ProviderSetting $r) => $r->is_enabled ? 'Disable' : 'Enable')
                ->color(fn (ProviderSetting $r) => $r->is_enabled ? 'danger' : 'success')
                ->requiresConfirmation()
                ->action(function (ProviderSetting $r) {
                    $r->update(['is_enabled' => ! $r->is_enabled]);
                    app(AuditLogger::class)->log('admin.provider_toggled', null, ['provider' => $r->provider, 'enabled' => $r->is_enabled]);
                    Notification::make()->title($r->is_enabled ? 'Provider enabled.' : 'Provider disabled. Calls are blocked before sending.')->success()->send();
                }),
            EditAction::make(),
        ]);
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
