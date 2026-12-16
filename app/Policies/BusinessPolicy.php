<?php

namespace App\Policies;

use App\Enums\Permission;
use App\Models\Business;
use App\Models\User;
use App\Support\Tenancy\TenantContext;

/**
 * Second isolation layer on top of the OrganizationScope: every check verifies that the
 * business belongs to an organization the user is a member of with the right permission.
 */
class BusinessPolicy
{
    public function __construct(private readonly TenantContext $tenant) {}

    public function viewAny(User $user): bool
    {
        return $this->tenant->has() && $user->hasPermissionIn($this->tenant->id(), Permission::ViewBusinesses);
    }

    public function view(User $user, Business $business): bool
    {
        return $user->hasPermissionIn($business->organization_id, Permission::ViewBusinesses);
    }

    public function create(User $user): bool
    {
        return $this->tenant->has() && $user->hasPermissionIn($this->tenant->id(), Permission::ManageBusinesses);
    }

    public function update(User $user, Business $business): bool
    {
        return $user->hasPermissionIn($business->organization_id, Permission::ManageBusinesses);
    }

    public function delete(User $user, Business $business): bool
    {
        return $user->hasPermissionIn($business->organization_id, Permission::ManageBusinesses);
    }

    public function runScan(User $user, Business $business): bool
    {
        return $user->hasPermissionIn($business->organization_id, Permission::RunScans);
    }

    /** Starting paid AI work (reports, GEO runs, content, advisor) follows the scan permission. */
    public function useAi(User $user, Business $business): bool
    {
        return $user->hasPermissionIn($business->organization_id, Permission::RunScans);
    }
}
