<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\ApiUsageLogResource\Pages;
use App\Models\ApiUsageLog;
use App\Modules\Integrations\Support\GoogleErrorReason;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\Summarizers\Sum;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ApiUsageLogResource extends Resource
{
    use SuperAdminAuthorization;

    protected static ?string $model = ApiUsageLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'API usage & costs';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $usd = fn ($state) => '$'.number_format(((int) $state) / 1_000_000, 4);

        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('provider')->badge()->searchable(),
                TextColumn::make('operation')->searchable(),
                TextColumn::make('organization.name')->placeholder('—'),
                TextColumn::make('units')->numeric(),
                TextColumn::make('cost_micros')->label('Cost (USD)')->formatStateUsing($usd)
                    ->summarize(Sum::make()->formatStateUsing($usd)),
                IconColumn::make('success')->boolean(),
                TextColumn::make('error')->placeholder('—')->wrap()
                    ->description(fn (ApiUsageLog $record) => GoogleErrorReason::fromStoredError($record->error)?->hint()),
                IconColumn::make('cached')->boolean(),
            ])
            ->filters([
                SelectFilter::make('provider')->options(fn () => ApiUsageLog::query()->distinct()->pluck('provider', 'provider')->all()),
                Filter::make('failed')->query(fn (Builder $q) => $q->where('success', false)),
                Filter::make('today')->query(fn (Builder $q) => $q->where('created_at', '>=', now()->startOfDay())),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListApiUsageLogs::route('/')];
    }
}
