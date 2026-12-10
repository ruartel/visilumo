<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Organization;
use App\Models\User;

class OrganizationPolicy
{
    public function view(User $user, Organization $organization): bool
    {
        return $user->belongsToOrganization($organization);
    }

    public function update(User $user, Organization $organization): bool
    {
        return $user->hasPermissionIn($organization, Permission::ManageOrganization);
    }

    public function manageMembers(User $user, Organization $organization): bool
    {
        return $user->hasPermissionIn($organization, Permission::ManageMembers);
    }

    public function viewBilling(User $user, Organization $organization): bool
    {
        return $user->hasPermissionIn($organization, Permission::ViewBilling);
    }

    public function delete(User $user, Organization $organization): bool
    {
        return $user->hasPermissionIn($organization, Permission::DeleteOrganization);
    }
}
