<?php

namespace App\Filament\Resources;

use App\Filament\Concerns\SuperAdminAuthorization;
use App\Filament\Resources\AuditLogResource\Pages;
use App\Models\AuditLog;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/** Read-only, append-only audit trail. */
class AuditLogResource extends Resource
{
    use SuperAdminAuthorization;

    protected static ?string $model = AuditLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Operations';

    public static function canCreate(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('action')->badge()->searchable(),
                TextColumn::make('user.email')->placeholder('system')->searchable(),
                TextColumn::make('organization.name')->placeholder('—'),
                TextColumn::make('subject_type')->formatStateUsing(fn ($state) => class_basename((string) $state))->placeholder('—'),
                TextColumn::make('subject_id')->placeholder('—'),
                TextColumn::make('metadata')->formatStateUsing(fn ($state) => is_array($state) ? json_encode($state, JSON_UNESCAPED_UNICODE) : (string) $state)->limit(60)->wrap(),
                TextColumn::make('ip_address')->toggleable(isToggledHiddenByDefault: true),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListAuditLogs::route('/')];
    }
}
