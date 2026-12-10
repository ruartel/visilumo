<?php

namespace App\Filament\Resources;

use App\Enums\BillingInterval;
use App\Enums\SubscriptionStatus;
use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\SubscriptionResource\Pages;
use App\Models\Subscription;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Manual subscription administration. In Phase 2, provider-backed subscriptions are
 * changed only through the billing service (never by editing rows directly).
 */
class SubscriptionResource extends Resource
{
    use SuperAdminAuthorization;

    protected static ?string $model = Subscription::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 2;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('plan_id')->relationship('plan', 'code')->required(),
            Select::make('status')->options(collect(SubscriptionStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->name]))->required(),
            Select::make('billing_interval')->options(collect(BillingInterval::cases())->mapWithKeys(fn ($s) => [$s->value => $s->name]))->required(),
            Toggle::make('cancel_at_period_end'),
            DateTimePicker::make('current_period_starts_at'),
            DateTimePicker::make('current_period_ends_at'),
            DateTimePicker::make('trial_ends_at'),
            DateTimePicker::make('canceled_at'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('organization.name')->searchable(),
                TextColumn::make('plan.code')->badge(),
                TextColumn::make('status')->badge(),
                TextColumn::make('billing_interval'),
                TextColumn::make('price_minor')->label('Price')->formatStateUsing(fn ($state, Subscription $r) => Money::format((int) $state, $r->currency, 'en')),
                TextColumn::make('provider')->placeholder('—'),
                TextColumn::make('current_period_ends_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(SubscriptionStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->name])),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListSubscriptions::route('/'),
            'edit' => Pages\EditSubscription::route('/{record}/edit'),
        ];
    }
}
