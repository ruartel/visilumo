<?php

namespace App\Filament\Resources;

use App\Enums\Feature;
use App\Enums\PlanBillingType;
use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\PlanResource\Pages;
use App\Models\Plan;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class PlanResource extends Resource
{
    use SuperAdminAuthorization;

    protected static ?string $model = Plan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static string|UnitEnum|null $navigationGroup = 'Billing';

    protected static ?int $navigationSort = 1;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Plan')->columns(2)->schema([
                TextInput::make('code')->required()->maxLength(32)->alphaDash()
                    ->unique(ignoreRecord: true)
                    ->disabledOn('edit')
                    ->helperText('Stable identifier used in code. Cannot be changed after creation.'),
                Select::make('billing_type')->options(collect(PlanBillingType::cases())->mapWithKeys(fn ($c) => [$c->value => $c->name]))->required(),
                TextInput::make('name.he')->label('Name (Hebrew)')->required()->maxLength(80),
                TextInput::make('name.en')->label('Name (English)')->required()->maxLength(80),
                Textarea::make('description.he')->label('Description (Hebrew)')->rows(2),
                Textarea::make('description.en')->label('Description (English)')->rows(2),
            ]),
            Section::make('Pricing')->description('All amounts are integers in minor units (agorot). 7900 = 79.00 ILS.')->columns(3)->schema([
                TextInput::make('currency')->required()->default('ILS')->length(3),
                TextInput::make('price_one_time_minor')->label('One-time price (minor)')->integer()->minValue(0),
                TextInput::make('price_monthly_minor')->label('Monthly price (minor)')->integer()->minValue(0),
                TextInput::make('price_annual_minor')->label('Annual price (minor)')->integer()->minValue(0),
                TextInput::make('trial_days')->integer()->minValue(0)->default(0)->required(),
                TextInput::make('sort_order')->integer()->default(0)->required(),
            ]),
            Section::make('Visibility')->columns(3)->schema([
                Toggle::make('is_active')->default(true),
                Toggle::make('is_public')->default(true),
                Toggle::make('is_default')->helperText('Assigned to new organizations. Exactly one plan should be default.'),
            ]),
            Section::make('Feature limits')
                ->description('Leave the limit empty for unlimited. 0 disables the feature. Features not listed are disabled.')
                ->schema([
                    Repeater::make('featureLimits')
                        ->relationship()
                        ->columns(2)
                        ->schema([
                            Select::make('feature')->options(Feature::options())->required()
                                ->distinct()
                                ->disableOptionsWhenSelectedInSiblingRepeaterItems(),
                            TextInput::make('limit_value')->label('Limit')->integer()->minValue(0)->nullable(),
                        ])
                        ->defaultItems(0),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                TextColumn::make('code')->badge()->searchable(),
                TextColumn::make('name')->formatStateUsing(fn ($state, Plan $record) => $record->localizedName('en')),
                TextColumn::make('billing_type')->badge(),
                TextColumn::make('price_monthly_minor')->label('Monthly')->formatStateUsing(fn ($state, Plan $r) => $state ? Money::format($state, $r->currency, 'en') : '—'),
                TextColumn::make('price_annual_minor')->label('Annual')->formatStateUsing(fn ($state, Plan $r) => $state ? Money::format($state, $r->currency, 'en') : '—'),
                TextColumn::make('price_one_time_minor')->label('One-time')->formatStateUsing(fn ($state, Plan $r) => $state ? Money::format($state, $r->currency, 'en') : '—'),
                IconColumn::make('is_active')->boolean(),
                IconColumn::make('is_public')->boolean(),
                IconColumn::make('is_default')->boolean(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListPlans::route('/'),
            'create' => Pages\CreatePlan::route('/create'),
            'edit' => Pages\EditPlan::route('/{record}/edit'),
        ];
    }
}
