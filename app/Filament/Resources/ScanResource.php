<?php

namespace App\Filament\Resources;

use App\Enums\ScanStatus;
use App\Enums\ScanType;
use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\ScanResource\Pages;
use App\Models\Scan;
use App\Modules\Audit\AuditLogger;
use App\Modules\Scans\Exceptions\ScanAlreadyRunning;
use App\Modules\Scans\ScanService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/** Scan operations for staff: inspect, cancel stuck scans, retry failed ones (no customer quota is consumed). */
class ScanResource extends Resource
{
    use SuperAdminAuthorization;

    protected static ?string $model = Scan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    protected static ?string $navigationLabel = 'Scans';

    protected static ?int $navigationSort = 1;

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function infolist(Schema $schema): Schema
    {
        $usd = fn ($state) => '$'.number_format(((int) $state) / 1_000_000, 4);

        return $schema->components([
            Section::make()->columns(3)->schema([
                TextEntry::make('business.name'),
                TextEntry::make('organization.name'),
                TextEntry::make('type')->formatStateUsing(fn (ScanType $state) => $state->value),
                TextEntry::make('status')->badge()->color(fn (ScanStatus $state) => $state->color())->formatStateUsing(fn (ScanStatus $state) => $state->value),
                TextEntry::make('trigger')->formatStateUsing(fn ($state) => $state?->value),
                TextEntry::make('progress')->suffix('%'),
                TextEntry::make('score')->placeholder('—'),
                TextEntry::make('cost_micros')->label('Actual cost (USD)')->formatStateUsing($usd),
                TextEntry::make('estimated_cost_micros')->label('Estimated (USD)')->formatStateUsing($usd),
                TextEntry::make('attempts'),
                TextEntry::make('error')->placeholder('—'),
                TextEntry::make('requester.email')->label('Requested by')->placeholder('system'),
                TextEntry::make('created_at')->dateTime(),
                TextEntry::make('started_at')->dateTime()->placeholder('—'),
                TextEntry::make('finished_at')->dateTime()->placeholder('—'),
            ]),
            Section::make('Steps')->schema([
                RepeatableEntry::make('steps')->columns(5)->schema([
                    TextEntry::make('step')->formatStateUsing(fn ($state) => $state->value),
                    TextEntry::make('status')->badge()->formatStateUsing(fn ($state) => $state->value),
                    TextEntry::make('reason')->placeholder('—'),
                    TextEntry::make('error')->placeholder('—'),
                    TextEntry::make('attempts'),
                ]),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('business.name')->searchable(),
                TextColumn::make('organization.name')->searchable()->toggleable(),
                TextColumn::make('type')->formatStateUsing(fn (ScanType $state) => $state->value),
                TextColumn::make('status')->badge()->color(fn (ScanStatus $state) => $state->color())->formatStateUsing(fn (ScanStatus $state) => $state->value),
                TextColumn::make('progress')->suffix('%'),
                TextColumn::make('score')->placeholder('—')->sortable(),
                TextColumn::make('cost_micros')->label('Cost (USD)')->formatStateUsing(fn ($state) => '$'.number_format(((int) $state) / 1_000_000, 4)),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(ScanStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->value])),
                SelectFilter::make('type')->options(collect(ScanType::cases())->mapWithKeys(fn ($s) => [$s->value => $s->value])),
                Filter::make('active')->query(fn (Builder $q) => $q->whereIn('status', [ScanStatus::Pending->value, ScanStatus::Running->value])),
            ])
            ->recordActions([
                ViewAction::make(),
                self::cancelAction(),
                self::retryAction(),
            ]);
    }

    public static function cancelAction(): Action
    {
        return Action::make('cancel')
            ->label('Cancel')
            ->color('danger')
            ->requiresConfirmation()
            ->visible(fn (Scan $record) => $record->status->isActive())
            ->action(function (Scan $record) {
                app(ScanService::class)->cancel($record);
                app(AuditLogger::class)->log('admin.scan_cancelled', $record, organizationId: $record->organization_id);
                Notification::make()->title('Scan cancelled. Quota was refunded.')->success()->send();
            });
    }

    public static function retryAction(): Action
    {
        return Action::make('retry')
            ->label('Retry')
            ->color('warning')
            ->requiresConfirmation()
            ->visible(fn (Scan $record) => in_array($record->status, [ScanStatus::Failed, ScanStatus::PartiallyCompleted, ScanStatus::Cancelled], true))
            ->action(function (Scan $record) {
                try {
                    app(ScanService::class)->retry($record);
                } catch (ScanAlreadyRunning $e) {
                    Notification::make()->title($e->getMessage())->danger()->send();

                    return;
                }
                app(AuditLogger::class)->log('admin.scan_retried', $record, organizationId: $record->organization_id);
                Notification::make()->title('Scan re-queued.')->success()->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListScans::route('/'),
            'view' => Pages\ViewScan::route('/{record}'),
        ];
    }
}
