<?php

namespace Tests\Feature\Tenancy;

use App\Enums\OrganizationRole;
use App\Livewire\KeywordManager;
use App\Models\Business;
use App\Models\BusinessKeyword;
use App\Models\Plan;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class TenantIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_business_index_only_lists_current_organization_businesses(): void
    {
        [$alice, $orgA] = $this->createTenant(Plan::BUSINESS);
        [, $orgB] = $this->createTenant(Plan::BUSINESS);

        Business::factory()->for($orgA)->create(['name' => 'Alice Bakery']);
        Business::factory()->for($orgB)->create(['name' => 'Bob Garage']);

        $this->actingAs($alice)->get('/businesses')
            ->assertOk()
            ->assertSee('Alice Bakery')
            ->assertDontSee('Bob Garage');
    }

    public function test_user_cannot_view_update_or_delete_another_organizations_business(): void
    {
        [$alice] = $this->createTenant();
        [, $orgB] = $this->createTenant();
        $foreign = Business::factory()->for($orgB)->create();

        $this->actingAs($alice);
        $this->get("/businesses/{$foreign->id}")->assertNotFound();
        $this->get("/businesses/{$foreign->id}/edit")->assertNotFound();
        $this->put("/businesses/{$foreign->id}", ['name' => 'Hacked', 'city' => 'X', 'locale' => 'he'])->assertNotFound();
        $this->delete("/businesses/{$foreign->id}")->assertNotFound();

        $this->assertDatabaseHas('businesses', ['id' => $foreign->id, 'name' => $foreign->name, 'deleted_at' => null]);
    }

    public function test_user_cannot_manage_members_or_settings_of_foreign_organization(): void
    {
        [$alice] = $this->createTenant();
        [, $orgB] = $this->createTenant();

        $this->actingAs($alice);
        $this->get("/organizations/{$orgB->id}/members")->assertForbidden();
        $this->get("/organizations/{$orgB->id}/settings")->assertForbidden();
        $this->put("/organizations/{$orgB->id}", ['name' => 'Hacked', 'locale' => 'he'])->assertForbidden();
        $this->post("/organizations/{$orgB->id}/switch")->assertForbidden();
    }

    public function test_global_scope_filters_queries_to_the_active_tenant(): void
    {
        [, $orgA] = $this->createTenant(Plan::BUSINESS);
        [, $orgB] = $this->createTenant(Plan::BUSINESS);
        Business::factory()->for($orgA)->count(2)->create();
        Business::factory()->for($orgB)->count(3)->create();

        $context = app(TenantContext::class);

        $this->assertSame(2, $context->runAs($orgA, fn () => Business::count()));
        $this->assertSame(3, $context->runAs($orgB, fn () => Business::count()));
        $this->assertSame(5, Business::count(), 'Without a tenant (admin/console) all rows are visible.');
    }

    public function test_cannot_create_tenant_records_for_another_organization(): void
    {
        [, $orgA] = $this->createTenant();
        [, $orgB] = $this->createTenant();

        $this->expectException(LogicException::class);

        app(TenantContext::class)->runAs($orgA, fn () => Business::factory()->for($orgB)->create());
    }

    public function test_tenant_records_cannot_be_moved_between_organizations(): void
    {
        [, $orgA] = $this->createTenant();
        [, $orgB] = $this->createTenant();
        $business = Business::factory()->for($orgA)->create();

        $this->expectException(LogicException::class);
        $business->organization_id = $orgB->id;
        $business->save();
    }

    public function test_livewire_keyword_manager_rejects_foreign_business(): void
    {
        [$alice] = $this->createTenant();
        [, $orgB] = $this->createTenant();
        $foreign = Business::factory()->for($orgB)->create();
        $keyword = BusinessKeyword::forceCreate(['organization_id' => $orgB->id, 'business_id' => $foreign->id, 'keyword' => 'secret', 'locale' => 'he']);

        $this->actingAs($alice);

        Livewire::test(KeywordManager::class, ['business' => $foreign])->assertForbidden();

        $this->assertDatabaseHas('business_keywords', ['id' => $keyword->id]);
    }

    public function test_user_without_organization_is_sent_to_onboarding(): void
    {
        $this->seedPlans();
        $user = User::factory()->create();

        $this->actingAs($user)->get('/dashboard')->assertRedirect(route('organizations.create'));
    }

    public function test_removed_member_loses_access_immediately(): void
    {
        [$owner, $org] = $this->createTenant();
        $member = $this->addMember($org, OrganizationRole::Member);
        $business = Business::factory()->for($org)->create();

        $this->actingAs($member)->get("/businesses/{$business->id}")->assertOk();

        $org->members()->detach($member->id);

        $this->actingAs($member->fresh())->get("/businesses/{$business->id}")->assertRedirect(route('organizations.create'));
    }
}
