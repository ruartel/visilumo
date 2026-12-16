<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\Ai\ListGeoRuns;
use App\Models\GeoRun;
use App\Modules\Audit\AuditLogger;
use App\Modules\Geo\GeoRunService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class GeoRunResource extends Resource
{
    use SuperAdminAuthorization;

    protected static ?string $model = GeoRun::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAlt;

    protected static string|UnitEnum|null $navigationGroup = 'AI';

    protected static ?string $navigationLabel = 'GEO runs';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        $usd = fn ($s) => '$'.number_format(((int) $s) / 1_000_000, 4);

        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn (Builder $query) => $query->withoutGlobalScopes()->with(['business' => fn ($b) => $b->withoutGlobalScopes()]))->columns([
            TextColumn::make('created_at')->dateTime()->sortable(),
            TextColumn::make('business.name')->placeholder('—'),
            TextColumn::make('status')->badge(),
            TextColumn::make('providers')->formatStateUsing(fn ($state, GeoRun $r) => collect((array) $r->providers)->pluck('provider')->implode(', ')),
            TextColumn::make('planned_requests')->label('Planned'),
            TextColumn::make('completed_requests')->label('Done'),
            TextColumn::make('failed_requests')->label('Failed'),
            TextColumn::make('estimated_cost_micros')->label('Estimated')->formatStateUsing($usd),
            TextColumn::make('cost_micros')->label('Cost')->formatStateUsing($usd),
        ])->filters([
            SelectFilter::make('status')->options(['pending' => 'pending', 'running' => 'running', 'completed' => 'completed', 'partial' => 'partial', 'failed' => 'failed', 'cancelled' => 'cancelled']),
        ])->recordActions([
            Action::make('finish')->label('Finish now')->requiresConfirmation()
                ->visible(fn (GeoRun $r) => in_array($r->status, ['pending', 'running'], true))
                ->action(function (GeoRun $r) {
                    $service = app(GeoRunService::class);
                    $service->cancel($r, auth()->user());
                    $service->finish($r->refresh());
                    app(AuditLogger::class)->log('admin.geo_run_finished', null, ['run' => $r->getKey()]);
                }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListGeoRuns::route('/')];
    }
}
