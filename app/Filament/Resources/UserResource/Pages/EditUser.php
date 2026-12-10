<?php

namespace App\Filament\Resources\UserResource\Pages;

use App\Filament\Resources\UserResource;
use App\Modules\Audit\AuditLogger;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditUser extends EditRecord
{
    protected static string $resource = UserResource::class;

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $isSuperAdmin = array_key_exists('is_super_admin', $data) ? (bool) $data['is_super_admin'] : null;
        unset($data['is_super_admin']);

        $record->update($data);

        // is_super_admin is guarded from mass assignment; only this admin form may change it.
        if ($isSuperAdmin !== null && $isSuperAdmin !== (bool) $record->is_super_admin && ! $record->is(auth()->user())) {
            $record->forceFill(['is_super_admin' => $isSuperAdmin])->save();
            app(AuditLogger::class)->log('admin.super_admin_changed', $record, ['is_super_admin' => $isSuperAdmin]);
        }

        return $record;
    }
}
