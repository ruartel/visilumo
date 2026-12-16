<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\Ai\ListIntelligenceReports;
use App\Models\IntelligenceReport;
use App\Modules\Audit\AuditLogger;
use App\Modules\Intelligence\IntelligenceService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class IntelligenceReportResource extends Resource
{
    use SuperAdminAuthorization;

    protected static ?string $model = IntelligenceReport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLightBulb;

    protected static string|UnitEnum|null $navigationGroup = 'AI';

    protected static ?string $navigationLabel = 'Intelligence reports';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn (Builder $query) => $query->withoutGlobalScopes()->with(['business' => fn ($b) => $b->withoutGlobalScopes()]))->columns([
            TextColumn::make('created_at')->dateTime()->sortable(),
            TextColumn::make('business.name')->placeholder('—'),
            TextColumn::make('version'),
            TextColumn::make('depth'),
            TextColumn::make('status')->badge()->color(fn ($state) => match ($state) {
                'completed' => 'success', 'partial' => 'warning', 'failed' => 'danger', default => 'gray'
            }),
            TextColumn::make('components')->label('Components')->formatStateUsing(fn ($state, IntelligenceReport $r) => collect((array) $r->components)->map(fn ($s, $k) => $k.':'.($s['status'] ?? '?'))->implode(' ')),
            TextColumn::make('provider')->placeholder('—'),
            TextColumn::make('cost_micros')->label('Cost')->formatStateUsing(fn ($s) => '$'.number_format(((int) $s) / 1_000_000, 4)),
            TextColumn::make('error')->placeholder('—'),
        ])->filters([
            SelectFilter::make('status')->options(['pending' => 'pending', 'running' => 'running', 'completed' => 'completed', 'partial' => 'partial', 'failed' => 'failed', 'cancelled' => 'cancelled']),
        ])->recordActions([
            Action::make('retry')->label('Retry failed parts')->requiresConfirmation()
                ->visible(fn (IntelligenceReport $r) => in_array($r->status, ['partial', 'failed'], true))
                ->action(function (IntelligenceReport $r) {
                    app(IntelligenceService::class)->retryFailed($r);
                    app(AuditLogger::class)->log('admin.intelligence_retry', null, ['report' => $r->getKey()]);
                }),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListIntelligenceReports::route('/')];
    }
}
