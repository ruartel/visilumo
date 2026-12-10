<?php

namespace App\Filament\Resources;

use App\Enums\BusinessStatus;
use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\BusinessResource\Pages;
use App\Models\Business;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/** Read-only for support. Customer data is edited by customers, not by staff. */
class BusinessResource extends Resource
{
    use SuperAdminAuthorization;

    protected static ?string $model = Business::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = 'Customers';

    protected static ?int $navigationSort = 3;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columns(2)->schema([
                TextEntry::make('name'),
                TextEntry::make('organization.name'),
                TextEntry::make('category'),
                TextEntry::make('status')->badge(),
                TextEntry::make('website_url'),
                TextEntry::make('phone'),
                TextEntry::make('locations_count')->state(fn (Business $r) => $r->locations()->count())->label('Locations'),
                TextEntry::make('keywords_count')->state(fn (Business $r) => $r->keywords()->count())->label('Keywords'),
                TextEntry::make('competitors_count')->state(fn (Business $r) => $r->competitors()->count())->label('Competitors'),
                TextEntry::make('created_at')->dateTime(),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('organization.name')->searchable(),
                TextColumn::make('category')->toggleable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('last_scanned_at')->dateTime()->sortable(),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(BusinessStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->name])),
            ])
            ->recordActions([ViewAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListBusinesses::route('/'),
            'view' => Pages\ViewBusiness::route('/{record}'),
        ];
    }
}
