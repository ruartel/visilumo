<?php

namespace Tests\Feature\Account;

use App\Enums\OrganizationRole;
use App\Models\Business;
use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_deleting_account_deletes_solely_owned_organizations_and_their_data(): void
    {
        [$owner, $org] = $this->createTenant();
        $business = Business::factory()->for($org)->create();

        $this->actingAs($owner)->delete('/profile', ['password' => 'password'])->assertRedirect('/');

        $this->assertDatabaseMissing('users', ['id' => $owner->id]);
        $this->assertDatabaseMissing('organizations', ['id' => $org->id]);
        $this->assertDatabaseMissing('businesses', ['id' => $business->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'organization.deleted']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.deleted']);
    }

    public function test_deleting_a_member_account_keeps_the_organization(): void
    {
        [, $org] = $this->createTenant(Plan::BUSINESS);
        $member = $this->addMember($org, OrganizationRole::Member);
        $business = Business::factory()->for($org)->create();

        $this->actingAs($member)->delete('/profile', ['password' => 'password']);

        $this->assertDatabaseMissing('users', ['id' => $member->id]);
        $this->assertDatabaseHas('organizations', ['id' => $org->id]);
        $this->assertDatabaseHas('businesses', ['id' => $business->id]);
        $this->assertDatabaseMissing('organization_user', ['user_id' => $member->id]);
    }
}
