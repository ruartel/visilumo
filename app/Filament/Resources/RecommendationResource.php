<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\Ai\ListRecommendations;
use App\Models\Recommendation;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Read-only overview of recommendations across customers (quality monitoring). */
class RecommendationResource extends Resource
{
    use SuperAdminAuthorization;

    protected static ?string $model = Recommendation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static string|UnitEnum|null $navigationGroup = 'AI';

    protected static ?string $navigationLabel = 'Recommendations';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn (Builder $query) => $query->withoutGlobalScopes()->with(['business' => fn ($b) => $b->withoutGlobalScopes()]))->columns([
            TextColumn::make('created_at')->date()->sortable(),
            TextColumn::make('business.name')->placeholder('—'),
            TextColumn::make('source')->badge(),
            TextColumn::make('category')->formatStateUsing(fn ($state) => $state?->value),
            TextColumn::make('priority')->formatStateUsing(fn ($state) => $state?->value)->badge(),
            TextColumn::make('priority_score')->sortable(),
            TextColumn::make('title')->limit(50)->searchable(),
            TextColumn::make('status')->formatStateUsing(fn ($state) => $state?->value),
            TextColumn::make('times_seen'),
        ])->filters([
            SelectFilter::make('source')->options(['rule' => 'rule', 'ai' => 'ai']),
            SelectFilter::make('status')->options(['new' => 'new', 'recurring' => 'recurring', 'resolved' => 'resolved', 'dismissed' => 'dismissed', 'not_applicable' => 'not_applicable']),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListRecommendations::route('/')];
    }
}
