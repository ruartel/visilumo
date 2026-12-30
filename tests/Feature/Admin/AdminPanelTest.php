<?php

namespace Tests\Feature\Admin;

use App\Filament\Pages\ScanSettings;
use App\Filament\Resources\PlanResource\Pages\EditPlan;
use App\Filament\Resources\ProviderSettingResource\Pages\CreateProviderSetting;
use App\Models\AiExecution;
use App\Models\Business;
use App\Models\Plan;
use App\Models\ProviderSetting;
use App\Models\User;
use App\Modules\Integrations\Support\ApiUsageRecorder;
use App\Modules\Integrations\Support\GoogleErrorReason;
use App\Modules\Integrations\Support\ProviderCredentials;
use App\Modules\Integrations\Support\ProviderPricing;
use App\Modules\Settings\SystemSettings;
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
            '/admin/provider-settings', '/admin/provider-settings/create', '/admin/scans', '/admin/api-budgets', '/admin/scan-settings'] as $url) {
            $this->get($url)->assertOk();
        }
        $this->get('/admin/plans/'.Plan::first()->id.'/edit')->assertOk();
        $this->get('/admin/organizations/'.$org->id.'/edit')->assertOk();
        $this->get('/admin/businesses/'.Business::first()->id)->assertOk();
    }

    public function test_api_usage_screen_explains_known_google_errors(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();
        app(ApiUsageRecorder::class)->record('google_places', 'business.find', ['success' => false, 'http_status' => 403, 'error' => 'http_403:API_KEY_HTTP_REFERRER_BLOCKED']);

        $this->actingAs($admin)->get('/admin/api-usage-logs')->assertOk()
            ->assertSee('http_403:API_KEY_HTTP_REFERRER_BLOCKED')
            ->assertSee(GoogleErrorReason::KeyReferrerBlocked->hint());
    }

    public function test_ai_executions_screen_explains_why_a_call_was_blocked(): void
    {
        AiExecution::create(['task_type' => 'geo_visibility_query', 'provider' => 'openai', 'model' => 'gpt-5.4-mini', 'status' => 'blocked', 'error_code' => 'provider_unavailable:paid_apis_disabled']);

        $this->actingAs($this->superAdmin())->get('/admin/ai-executions')->assertOk()
            ->assertSee('provider_unavailable:paid_apis_disabled')
            ->assertSee('VISILUMO_PAID_APIS_ENABLED=true');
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

    public function test_characters_added_by_copy_and_paste_are_removed_from_provider_keys(): void
    {
        $this->actingAs($this->superAdmin());
        Filament::setCurrentPanel('admin');
        $pasted = " \u{200F}\u{00A0}sk-test-pasted\u{200E}\n";

        Livewire::test(CreateProviderSetting::class)
            ->fillForm(['provider' => 'openai', 'is_enabled' => true, 'new_api_key' => $pasted])
            ->call('create')
            ->assertHasNoFormErrors();
        $setting = ProviderSetting::where('provider', 'openai')->first();
        $this->assertSame('sk-test-pasted', $setting->credentials['api_key']);

        // A key saved before this cleanup existed is cleaned when it is read; a blank one falls back to .env.
        $setting->update(['credentials' => ['api_key' => $pasted]]);
        $this->assertSame('sk-test-pasted', app(ProviderCredentials::class)->get('openai', 'api_key'));
        config(['visilumo.credentials.openai.api_key' => 'sk-from-env']);
        $setting->update(['credentials' => ['api_key' => ' ']]);
        $this->assertSame('sk-from-env', app(ProviderCredentials::class)->get('openai', 'api_key'));
    }

    public function test_regular_users_cannot_open_operations_pages(): void
    {
        $this->seedPlans();
        [$owner] = $this->createTenant();

        foreach (['/admin/scans', '/admin/api-budgets', '/admin/scan-settings'] as $url) {
            $this->actingAs($owner)->get($url)->assertForbidden();
        }
    }

    public function test_dataforseo_credentials_and_prices_are_stored_safely(): void
    {
        $this->actingAs($this->superAdmin());
        Filament::setCurrentPanel('admin');

        Livewire::test(CreateProviderSetting::class)
            ->fillForm(['provider' => 'dataforseo', 'is_enabled' => false, 'new_login' => 'me@example.com', 'new_password' => 'dfs-secret-pw',
                'unit_costs' => [['key' => 'search.query', 'value' => '2000'], ['key' => 'bad key', 'value' => '5'], ['key' => 'business.get', 'value' => '-1']]])
            ->call('create')
            ->assertHasNoFormErrors();

        $setting = ProviderSetting::where('provider', 'dataforseo')->first();
        $this->assertSame('dfs-secret-pw', $setting->credentials['password']);
        $this->assertSame(['search.query' => 2000], $setting->options['unit_costs'], 'Invalid operations and negative prices are dropped.');
        $this->assertSame(2000, app(ProviderPricing::class)->unitCost('dataforseo', 'search.query'));
        $this->assertStringNotContainsString('dfs-secret-pw', (string) DB::table('provider_settings')->where('provider', 'dataforseo')->value('credentials'));
    }

    public function test_scan_settings_are_whitelisted_and_clamped(): void
    {
        $this->actingAs($this->superAdmin());
        Filament::setCurrentPanel('admin');

        Livewire::test(ScanSettings::class)
            ->set('data.scoring__weights__search', 40)
            ->set('data.retention__google_places_content_days', 30)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(40, config('visilumo.scoring.weights.search'));
        $settings = app(SystemSettings::class);
        $settings->setConfigOverrides(['retention.google_places_content_days' => 365, 'credentials.dataforseo.password' => 'x']);
        $this->assertSame(30, $settings->configOverrides()['retention.google_places_content_days'], 'Clamped to the 30-day maximum.');
        $this->assertArrayNotHasKey('credentials.dataforseo.password', $settings->configOverrides());
    }
}
