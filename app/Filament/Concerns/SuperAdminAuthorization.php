<?php

namespace App\Filament\Concerns;

use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Admin resources authorize on the super-admin flag instead of the customer-facing
 * model policies (which are tenant-aware and would deny staff access).
 * Panel access itself is already restricted by User::canAccessPanel().
 * Read-only resources additionally deny create/edit via canCreate()/canEdit() overrides.
 */
trait SuperAdminAuthorization
{
    public static function getAuthorizationResponse(string|UnitEnum $action, ?Model $record = null): Response
    {
        return auth()->user()?->is_super_admin === true
            ? Response::allow()
            : Response::deny();
    }
}
