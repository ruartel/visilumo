<?php

namespace Tests\Feature\Organizations;

use App\Enums\OrganizationRole;
use App\Models\Business;
use App\Models\Plan;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MemberManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_add_existing_user_as_member(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $colleague = User::factory()->create();

        $this->actingAs($owner)
            ->post("/organizations/{$org->id}/members", ['email' => $colleague->email, 'role' => 'member'])
            ->assertSessionHasNoErrors();

        $this->assertSame(OrganizationRole::Member, $colleague->roleIn($org));
        $this->assertDatabaseHas('audit_logs', ['action' => 'member.added', 'organization_id' => $org->id]);
    }

    public function test_team_member_limit_is_enforced(): void
    {
        [$owner, $org] = $this->createTenant(Plan::FREE); // FREE allows 1 member (the owner).
        $colleague = User::factory()->create();

        $this->actingAs($owner)
            ->post("/organizations/{$org->id}/members", ['email' => $colleague->email, 'role' => 'member'])
            ->assertSessionHas('error');

        $this->assertNull($colleague->roleIn($org));
    }

    public function test_owner_role_cannot_be_assigned_through_the_form(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $colleague = User::factory()->create();

        $this->actingAs($owner)
            ->post("/organizations/{$org->id}/members", ['email' => $colleague->email, 'role' => 'owner'])
            ->assertSessionHasErrors('role');
    }

    public function test_member_and_viewer_cannot_manage_members(): void
    {
        [, $org] = $this->createTenant(Plan::BUSINESS);
        $member = $this->addMember($org, OrganizationRole::Member);
        $viewer = $this->addMember($org, OrganizationRole::Viewer);
        $target = User::factory()->create();

        foreach ([$member, $viewer] as $user) {
            $this->actingAs($user)
                ->post("/organizations/{$org->id}/members", ['email' => $target->email, 'role' => 'viewer'])
                ->assertForbidden();
        }
    }

    public function test_admin_can_change_roles_but_not_owner(): void
    {
        [$owner, $org] = $this->createTenant(Plan::BUSINESS);
        $admin = $this->addMember($org, OrganizationRole::Admin);
        $member = $this->addMember($org, OrganizationRole::Member);

        $this->actingAs($admin)->put("/organizations/{$org->id}/members/{$member->id}", ['role' => 'viewer']);
        $this->assertSame(OrganizationRole::Viewer, $member->roleIn($org));

        $this->actingAs($admin)->put("/organizations/{$org->id}/members/{$owner->id}", ['role' => 'viewer'])
            ->assertSessionHas('error');
        $this->assertSame(OrganizationRole::Owner, $owner->roleIn($org));
    }

    public function test_last_owner_cannot_be_removed(): void
    {
        [$owner, $org] = $this->createTenant(Plan::BUSINESS);

        $this->actingAs($owner)->delete("/organizations/{$org->id}/members/{$owner->id}")->assertSessionHas('error');
        $this->assertTrue($owner->belongsToOrganization($org));
    }

    public function test_user_can_create_and_switch_between_own_organizations(): void
    {
        [$owner, $first] = $this->createTenant();

        $this->actingAs($owner)->post('/organizations', ['name' => 'Second Org'])->assertRedirect(route('dashboard'));
        $second = $owner->fresh()->currentOrganization;
        $this->assertSame('Second Org', $second->name);

        $this->actingAs($owner->fresh())->post("/organizations/{$first->id}/switch")->assertRedirect(route('dashboard'));
        $this->assertSame($first->id, $owner->fresh()->current_organization_id);
    }

    public function test_owner_can_delete_organization_with_name_confirmation(): void
    {
        [$owner, $org] = $this->createTenant();
        Business::factory()->for($org)->create();

        $this->actingAs($owner)->delete("/organizations/{$org->id}", ['confirm_name' => 'wrong'])->assertSessionHasErrors('confirm_name');
        $this->assertDatabaseHas('organizations', ['id' => $org->id]);

        $this->actingAs($owner)->delete("/organizations/{$org->id}", ['confirm_name' => $org->name]);
        $this->assertDatabaseMissing('organizations', ['id' => $org->id]);
        $this->assertDatabaseMissing('businesses', ['organization_id' => $org->id]);
    }

    public function test_admin_cannot_delete_organization(): void
    {
        [, $org] = $this->createTenant(Plan::BUSINESS);
        $admin = $this->addMember($org, OrganizationRole::Admin);

        $this->actingAs($admin)->delete("/organizations/{$org->id}", ['confirm_name' => $org->name])->assertForbidden();
    }
}
