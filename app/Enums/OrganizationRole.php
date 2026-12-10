<?php

namespace App\Enums;

enum OrganizationRole: string
{
    case Owner = 'owner';
    case Admin = 'admin';
    case Member = 'member';
    case Viewer = 'viewer';

    public function label(): string
    {
        return __('roles.'.$this->value);
    }

    /**
     * Permissions granted to this role inside an organization.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::Owner => Permission::cases(),
            self::Admin => [
                Permission::ViewBusinesses,
                Permission::ManageBusinesses,
                Permission::RunScans,
                Permission::ManageMembers,
                Permission::ManageOrganization,
                Permission::ViewBilling,
            ],
            self::Member => [
                Permission::ViewBusinesses,
                Permission::ManageBusinesses,
                Permission::RunScans,
            ],
            self::Viewer => [
                Permission::ViewBusinesses,
            ],
        };
    }

    public function can(Permission $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /**
     * Roles that can be assigned through the team management UI.
     * Ownership is transferred through a dedicated flow, never assigned directly.
     *
     * @return list<self>
     */
    public static function assignable(): array
    {
        return [self::Admin, self::Member, self::Viewer];
    }
}
