<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\PlanResource\Pages\EditPlan;
use App\Filament\Resources\ProviderSettingResource\Pages\CreateProviderSetting;
use App\Models\Business;
use App\Models\Plan;
use App\Models\ProviderSetting;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Database\Eloquent\MassAssignmentException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private function superAdmin(): User
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();

        return $admin;
    }

    public function test_regular_users_cannot_access_admin_panel(): void
    {
        [$owner] = $this->createTenant();

        $this->actingAs($owner)->get('/admin')->assertForbidden();
        $this->actingAs($owner)->get('/admin/plans')->assertForbidden();
    }

    public function test_is_super_admin_cannot_be_mass_assigned(): void
    {
        $user = User::factory()->create();

        try {
            // Strict mode (non-production) throws; production silently discards it.
            $user->fill(['is_super_admin' => true])->save();
        } catch (MassAssignmentException) {
        }

        $this->assertFalse($user->fresh()->is_super_admin);
    }

    public function test_super_admin_can_open_every_admin_page(): void
    {
        $this->seedPlans();
        [, $org] = $this->createTenant();
        Business::factory()->for($org)->create();
        $admin = $this->superAdmin();

        $this->actingAs($admin);
        foreach (['/admin', '/admin/users', '/admin/organizations', '/admin/businesses', '/admin/plans',
            '/admin/plans/create', '/admin/subscriptions', '/admin/api-usage-logs', '/admin/audit-logs',
            '/admin/provider-settings', '/admin/provider-settings/create'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin/plans/'.Plan::first()->id.'/edit')->assertOk();
        $this->get('/admin/organizations/'.$org->id.'/edit')->assertOk();
        $this->get('/admin/businesses/'.Business::first()->id)->assertOk();
    }

    public function test_super_admin_can_change_plan_price_and_limits(): void
    {
        $this->seedPlans();
        $this->actingAs($this->superAdmin());
        Filament::setCurrentPanel('admin');
        $plan = Plan::where('code', Plan::PRO)->first();

        Livewire::test(EditPlan::class, ['record' => $plan->getRouteKey()])
            ->fillForm(['price_monthly_minor' => 8900])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(8900, $plan->fresh()->price_monthly_minor);
    }

    public function test_provider_credentials_are_encrypted_at_rest(): void
    {
        $this->actingAs($this->superAdmin());
        Filament::setCurrentPanel('admin');

        Livewire::test(CreateProviderSetting::class)
            ->fillForm(['provider' => 'openai', 'is_enabled' => false, 'new_api_key' => 'sk-test-secret-123', 'daily_budget_usd' => '2.5'])
            ->call('create')
            ->assertHasNoFormErrors();

        $setting = ProviderSetting::where('provider', 'openai')->first();
        $this->assertSame('sk-test-secret-123', $setting->credentials['api_key']);
        $this->assertSame(2_500_000, $setting->daily_budget_micros);

        $raw = DB::table('provider_settings')->where('provider', 'openai')->value('credentials');
        $this->assertStringNotContainsString('sk-test-secret-123', $raw);
        $this->assertArrayNotHasKey('credentials', $setting->toArray());

        $this->get('/admin/provider-settings/'.$setting->id.'/edit')->assertOk()->assertDontSee('sk-test-secret-123');
    }
}
