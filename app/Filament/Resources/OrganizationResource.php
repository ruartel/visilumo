<?php

namespace App\Filament\Resources;

use App\Enums\AppLocale;
use App\Enums\Feature;
use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\OrganizationResource\Pages;
use App\Models\Organization;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class OrganizationResource extends Resource
{
    use SuperAdminAuthorization;

    protected static ?string $model = Organization::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Customers';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Organization')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(120),
                TextInput::make('slug')->disabled(),
                Select::make('locale')->options(collect(AppLocale::cases())->mapWithKeys(fn ($l) => [$l->value => $l->nativeName()]))->required(),
                TextInput::make('billing_email')->email(),
                TextInput::make('tax_id'),
            ]),
            Section::make('Feature limit overrides')
                ->description('Overrides take precedence over the plan (e.g. AGENCY custom deals). Empty limit = unlimited.')
                ->schema([
                    Repeater::make('featureOverrides')->relationship()->columns(4)->defaultItems(0)->schema([
                        Select::make('feature')->options(Feature::options())->required()->distinct(),
                        TextInput::make('limit_value')->integer()->minValue(0)->nullable(),
                        TextInput::make('reason')->maxLength(255),
                        DateTimePicker::make('expires_at'),
                    ]),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('owner.email')->label('Owner')->searchable(),
                TextColumn::make('activeSubscription.plan.code')->label('Plan')->badge(),
                TextColumn::make('members_count')->counts('members')->label('Members'),
                TextColumn::make('businesses_count')->counts('businesses')->label('Businesses'),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([EditAction::make()]);
    }

    /** @return Builder<Organization> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrganizations::route('/'),
            'edit' => Pages\EditOrganization::route('/{record}/edit'),
        ];
    }
}
