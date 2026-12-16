<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\Ai\ListGeneratedContents;
use App\Models\GeneratedContent;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Content generation activity. Metadata only: the customer's drafts are not shown to staff. */
class GeneratedContentResource extends Resource
{
    use SuperAdminAuthorization;

    protected static ?string $model = GeneratedContent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected static string|UnitEnum|null $navigationGroup = 'AI';

    protected static ?string $navigationLabel = 'Generated content';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn (Builder $query) => $query->withoutGlobalScopes()->with(['business' => fn ($b) => $b->withoutGlobalScopes()]))->columns([
            TextColumn::make('created_at')->dateTime()->sortable(),
            TextColumn::make('business.name')->placeholder('—'),
            TextColumn::make('content_type')->formatStateUsing(fn ($state) => $state?->value),
            TextColumn::make('locale'),
            TextColumn::make('status'),
            TextColumn::make('length')->state(fn (GeneratedContent $r) => mb_strlen((string) $r->content))->suffix(' chars'),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListGeneratedContents::route('/')];
    }
}
