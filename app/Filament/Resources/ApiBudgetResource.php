<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\ApiBudgetResource\Pages;
use App\Models\ApiBudget;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Live budget counters (read-only). Each paid call reserves its estimate atomically on every applicable row
 * (global daily/monthly, provider daily, organization monthly, scan) and settles to the actual cost.
 */
class ApiBudgetResource extends Resource
{
    use SuperAdminAuthorization;

    protected static ?string $model = ApiBudget::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'API budgets';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $usd = fn ($state) => $state === null ? 'no cap' : '$'.number_format(((int) $state) / 1_000_000, 4);

        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('scope')->badge()->searchable(),
                TextColumn::make('scope_id')->label('ID')->formatStateUsing(fn ($state) => $state ?: '—'),
                TextColumn::make('period'),
                TextColumn::make('period_key')->label('Period'),
                TextColumn::make('limit_micros')->label('Limit')->formatStateUsing($usd),
                TextColumn::make('reserved_micros')->label('Reserved')->formatStateUsing($usd),
                TextColumn::make('spent_micros')->label('Spent')->formatStateUsing($usd)->sortable(),
                TextColumn::make('remaining')->label('Remaining')
                    ->state(fn (ApiBudget $r) => $r->remainingMicros())->formatStateUsing($usd),
                TextColumn::make('requests')->numeric(),
                TextColumn::make('updated_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('period')->options(['daily' => 'daily', 'monthly' => 'monthly', 'scan' => 'scan']),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListApiBudgets::route('/')];
    }
}
