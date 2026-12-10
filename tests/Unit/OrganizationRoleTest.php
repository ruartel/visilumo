<?php

namespace Tests\Unit;

use App\Enums\OrganizationRole;
use App\Enums\Permission;
use PHPUnit\Framework\TestCase;

class OrganizationRoleTest extends TestCase
{
    public function test_permission_matrix(): void
    {
        $this->assertTrue(OrganizationRole::Owner->can(Permission::DeleteOrganization));
        $this->assertTrue(OrganizationRole::Owner->can(Permission::ManageBilling));
        $this->assertFalse(OrganizationRole::Admin->can(Permission::DeleteOrganization));
        $this->assertFalse(OrganizationRole::Admin->can(Permission::ManageBilling));
        $this->assertTrue(OrganizationRole::Admin->can(Permission::ManageMembers));
        $this->assertTrue(OrganizationRole::Member->can(Permission::ManageBusinesses));
        $this->assertFalse(OrganizationRole::Member->can(Permission::ManageMembers));
        $this->assertSame([Permission::ViewBusinesses], OrganizationRole::Viewer->permissions());
        $this->assertNotContains(OrganizationRole::Owner, OrganizationRole::assignable());
    }
}
