<?php

namespace Tests\Feature\Discovery;

use App\Enums\BusinessStatus;
use App\Enums\OrganizationRole;
use App\Enums\OwnershipStatus;
use App\Enums\ScanStatus;
use App\Livewire\BusinessOnboarding;
use App\Models\Business;
use App\Models\BusinessDiscoveryCandidate;
use App\Models\Plan;
use App\Models\Scan;
use App\Models\ScanFinding;
use App\Modules\Integrations\Contracts\BusinessDataProviderInterface;
use App\Modules\Integrations\Exceptions\ProviderNotConfigured;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;
use App\Modules\Integrations\Exceptions\TransientProviderError;
use App\Modules\Integrations\Support\GoogleErrorReason;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesScannableBusinesses;
use Tests\TestCase;

class OnboardingWizardTest extends TestCase
{
    use CreatesScannableBusinesses, RefreshDatabase;

    private function stepOne(array $overrides = []): array
    {
        return array_merge([
            'name' => 'מרפאת שיניים אור',
            'alternative_names' => 'אור שיניים, Or Dental',
            'category' => 'מרפאת שיניים',
            'country_code' => 'IL',
            'city' => 'חיפה',
            'address_line' => 'הרצל 10',
            'website_url' => 'or-dental.example.com',
            'phone' => '04-7654321',
            'locale' => 'he',
            'services' => 'הלבנת שיניים, שתלים',
            'service_areas' => 'קריות',
        ], $overrides);
    }

    /** Livewire::test() skips route middleware; set the tenant like the `tenant` middleware does. */
    private function wizard($user, $org, array $params = [])
    {
        app(TenantContext::class)->set($org);

        return Livewire::actingAs($user)->test(BusinessOnboarding::class, $params);
    }

    private function fill($component, array $values)
    {
        foreach ($values as $key => $value) {
            $component->set($key, $value);
        }

        return $component;
    }

    public function test_owner_completes_all_five_steps_and_lands_on_live_scan(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $this->actingAs($owner)->get(route('businesses.onboarding.create'))->assertOk()->assertSee(__('onboarding.steps.information'));

        $wizard = $this->fill($this->wizard($owner, $org), $this->stepOne())
            ->call('saveInformation')
            ->assertHasNoErrors()
            ->assertSet('step', 2);

        $business = Business::withoutGlobalScopes()->where('organization_id', $org->id)->sole();
        $this->assertSame(BusinessStatus::Onboarding, $business->status);
        $this->assertSame('https://or-dental.example.com', $business->website_url);
        $this->assertSame(['אור שיניים', 'Or Dental'], $business->alternative_names);
        $this->assertSame(['הלבנת שיניים', 'שתלים'], $business->services);
        $this->assertSame('user', $business->fieldSource('phone'));

        // Step 2: candidates with explained confidence; nothing is selected automatically.
        $wizard->call('discover')->assertSet('discovered', true)->assertSee('%');
        $candidates = BusinessDiscoveryCandidate::withoutGlobalScopes()->where('business_id', $business->id)->orderByDesc('confidence')->get();
        $this->assertGreaterThanOrEqual(2, $candidates->count());
        $this->assertSame(0, $candidates->where('is_selected', true)->count());
        $this->assertNull($business->fresh()->identity_provider_id);
        $this->assertNotEmpty($candidates->first()->match_breakdown['signals']);

        $best = $candidates->first();
        $wizard->call('selectCandidate', $best->id)->assertSet('step', 3);
        $business->refresh();
        $this->assertSame($best->provider_id, $business->identity_provider_id);
        $this->assertSame(OwnershipStatus::Unverified, $business->ownership_status, 'Selecting a listing is not ownership verification.');

        // Step 3: keep own phone, take category from the listing; correct the name.
        $wizard->set('choices.category', 'provider')
            ->set('confirm.name', 'מרפאת שיניים אור בע"מ')
            ->call('confirmInformation')
            ->assertHasNoErrors()
            ->assertSet('step', 4);
        $business->refresh();
        $this->assertSame('provider', $business->fieldSource('category'));
        $this->assertSame('user', $business->fieldSource('phone'));
        $this->assertSame('מרפאת שיניים אור בע"מ', $business->name);
        $this->assertNotNull($business->identity_confirmed_at);

        // Step 4: suggestions are prefilled and editable.
        $suggested = $wizard->get('keywords');
        $this->assertContains('מרפאת שיניים בחיפה', $suggested);
        $wizard->call('removeKeyword', 0)->set('newKeyword', 'שתלים בקריות')->call('addKeyword')->call('saveKeywords')->assertSet('step', 5);
        $this->assertContains('שתלים בקריות', $business->keywords()->withoutGlobalScopes()->pluck('keyword')->all());

        // Step 5: scan created, budget reserved/released, user redirected to progress.
        $wizard->call('startScan');
        $scan = Scan::withoutGlobalScopes()->where('business_id', $business->id)->sole();
        $wizard->assertRedirect(route('businesses.scans.show', [$business, $scan]));
        $this->assertSame(ScanStatus::Completed, $scan->status);
        $this->assertSame('onboarding', $scan->trigger->value);
        $this->assertSame(BusinessStatus::Active, $business->fresh()->status);
        $this->assertNull($business->fresh()->onboarding_step);
    }

    public function test_business_without_website_or_physical_location_is_supported(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);

        $wizard = $this->fill($this->wizard($owner, $org), $this->stepOne([
            'address_line' => '', 'city' => '', 'website_url' => '', 'service_areas' => 'חיפה, קריות',
        ]))
            ->set('has_physical_location', false)
            ->set('has_website', false)
            ->call('saveInformation')
            ->assertHasNoErrors();

        $business = Business::withoutGlobalScopes()->where('organization_id', $org->id)->sole();
        $this->assertNull($business->website_url);
        $this->assertFalse($business->has_physical_location);
        $this->assertSame(0, $business->locations()->withoutGlobalScopes()->count());

        $wizard->call('continueWithoutListing')->assertSet('step', 3)
            ->call('confirmInformation')->assertSet('step', 4);
        $this->assertContains('מרפאת שיניים בחיפה', $wizard->get('keywords'), 'Service areas drive suggestions.');
    }

    public function test_service_areas_required_without_physical_location_and_website_required_when_declared(): void
    {
        [$owner, $org] = $this->createTenant();

        $this->fill($this->wizard($owner, $org), $this->stepOne(['service_areas' => '', 'website_url' => '']))
            ->set('has_physical_location', false)
            ->call('saveInformation')
            ->assertHasErrors(['service_areas', 'website_url']);
    }

    public function test_unsafe_website_is_rejected(): void
    {
        [$owner, $org] = $this->createTenant();

        $this->fill($this->wizard($owner, $org), $this->stepOne(['website_url' => 'http://169.254.169.254/']))
            ->call('saveInformation')
            ->assertHasErrors(['website_url']);
    }

    public function test_business_limit_is_enforced_at_step_one(): void
    {
        [$owner, $org] = $this->createTenant(Plan::FREE);
        Business::factory()->for($org)->create();

        $this->fill($this->wizard($owner, $org), $this->stepOne())
            ->call('saveInformation')
            ->assertSet('step', 1)
            ->assertSet('errorMessage', fn ($m) => is_string($m) && $m !== '');

        $this->assertSame(1, Business::withoutGlobalScopes()->where('organization_id', $org->id)->count());
    }

    public function test_keyword_limit_is_enforced_at_step_four(): void
    {
        [$owner, $org] = $this->createTenant(Plan::FREE); // 5 keywords
        $business = $this->makeBusiness($org, $owner, keywords: [], linkListing: false);
        $business->forceFill(['status' => BusinessStatus::Onboarding, 'onboarding_step' => 4])->save();

        $this->wizard($owner, $org, ['business' => $business])
            ->assertSet('step', 4)
            ->set('keywords', ['a1', 'a2', 'a3', 'a4', 'a5', 'a6'])
            ->call('saveKeywords')
            ->assertSet('step', 4)
            ->assertSet('errorMessage', fn ($m) => is_string($m) && $m !== '');

        $this->assertSame(0, $business->keywords()->withoutGlobalScopes()->count());
    }

    public function test_listing_can_be_linked_after_setup_from_the_business_page_and_the_finding(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $viewer = $this->addMember($org, OrganizationRole::Viewer);
        $business = $this->makeBusiness($org, $owner, linkListing: false);
        $this->actingAs($owner)->post(route('businesses.scans.store', $business))->assertSessionHasNoErrors();
        $link = route('businesses.onboarding.edit', [$business, 'step' => 2]);

        $this->actingAs($owner)->get(route('businesses.show', $business))->assertOk()
            ->assertSee(__('onboarding.link_listing'))->assertSee(__('findings.fix_here'))->assertSee($link, false);
        $this->actingAs($viewer)->get(route('businesses.show', $business))->assertOk()->assertDontSee($link, false);
        $this->actingAs($viewer)->get($link)->assertForbidden();
        $this->actingAs($owner)->get($link)->assertOk()->assertSee(__('onboarding.discovery.search'));

        $wizard = $this->wizard($owner, $org, ['business' => $business, 'startStep' => 2])->assertSet('step', 2)->call('discover');
        $candidate = BusinessDiscoveryCandidate::withoutGlobalScopes()->where('business_id', $business->id)->orderByDesc('confidence')->first();
        $wizard->call('selectCandidate', $candidate->id)->assertSet('step', 3);

        $business->refresh();
        $this->assertSame($candidate->provider_id, $business->identity_provider_id);
        $this->assertSame(BusinessStatus::Active, $business->status);
    }

    public function test_edit_screen_offers_listing_search_and_findings_explain_the_fix(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $viewer = $this->addMember($org, OrganizationRole::Viewer);
        $business = $this->makeBusiness($org, $owner, linkListing: false);
        $business->forceFill(['description' => 'מרפאה משפחתית'])->save();
        $this->actingAs($owner)->post(route('businesses.scans.store', $business))->assertSessionHasNoErrors();
        $link = route('businesses.onboarding.edit', [$business, 'step' => 2]);

        $this->get(route('businesses.edit', $business))->assertOk()
            ->assertSee(__('onboarding.find_listing'))->assertSee($link, false)
            ->assertSee(ScanFinding::GOOGLE_ADD_LISTING_URL, false)->assertSee('name="services"', false);

        $finding = fn (string $rule) => ScanFinding::withoutGlobalScopes()->where('business_id', $business->id)->where('rule', $rule)->sole();
        $this->assertSame([__('onboarding.fields.services')], $finding('business_profile_incomplete')->missingFields());
        $this->assertCount(4, $finding('no_listing_linked')->steps());

        $this->get(route('businesses.show', $business))->assertOk()
            ->assertSee(__('findings.how_to_fix'))->assertSee($finding('no_listing_linked')->steps()[0])
            ->assertSee(ScanFinding::GOOGLE_ADD_LISTING_URL, false);
        $this->actingAs($viewer)->get(route('businesses.show', $business))->assertOk()
            ->assertSee(__('findings.how_to_fix'))->assertDontSee($link, false);
        $this->actingAs($viewer)->get(route('businesses.edit', $business))->assertForbidden();
    }

    public function test_requested_step_cannot_skip_ahead_of_unfinished_setup(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner, linkListing: false);
        $business->forceFill(['status' => BusinessStatus::Onboarding, 'onboarding_step' => 2])->save();

        $this->wizard($owner, $org, ['business' => $business, 'startStep' => 5])->assertSet('step', 2);
        $this->wizard($owner, $org, ['business' => $business, 'startStep' => 1])->assertSet('step', 1);
    }

    public function test_viewer_cannot_open_or_use_the_wizard(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $viewer = $this->addMember($org, OrganizationRole::Viewer);
        $business = $this->makeBusiness($org, $owner, linkListing: false);

        $this->actingAs($viewer)->get(route('businesses.onboarding.create'))->assertForbidden();
        $this->actingAs($viewer)->get(route('businesses.onboarding.edit', $business))->assertForbidden();
        $this->wizard($viewer, $org)->assertForbidden();
    }

    public function test_cross_tenant_business_and_candidate_are_not_reachable(): void
    {
        [$ownerA, $orgA] = $this->createTenant(Plan::PRO);
        [$ownerB, $orgB] = $this->createTenant(Plan::PRO);
        $foreign = $this->makeBusiness($orgB, $ownerB);
        $foreignCandidate = BusinessDiscoveryCandidate::withoutGlobalScopes()->where('business_id', $foreign->id)->first();

        $this->actingAs($ownerA)->get(route('businesses.onboarding.edit', $foreign))->assertNotFound();

        // Own business in step 2 cannot select another tenant's candidate.
        $own = $this->makeBusiness($orgA, $ownerA, linkListing: false);
        $own->forceFill(['status' => BusinessStatus::Onboarding, 'onboarding_step' => 2])->save();

        $this->wizard($ownerA, $orgA, ['business' => $own])
            ->call('selectCandidate', $foreignCandidate->id)
            ->assertNotFound();

        $this->assertNull($own->fresh()->identity_provider_id);
    }

    public function test_discovery_is_rate_limited_per_business(): void
    {
        config(['visilumo.rate_limits.discovery_searches_per_business_per_day' => 1]);
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner, linkListing: false);
        $business->forceFill(['status' => BusinessStatus::Onboarding, 'onboarding_step' => 2])->save();

        $this->wizard($owner, $org, ['business' => $business])
            ->call('discover')->assertSet('discoveryError', null)
            ->call('discover')->assertSet('discoveryError', __('onboarding.discovery.rate_limited'));
    }

    public function test_provider_failure_during_listing_search_shows_a_friendly_message(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner, linkListing: false);
        $failures = [
            new ProviderRequestFailed('google_places', 'http_403', 403, GoogleErrorReason::KeyIpBlocked),
            ProviderNotConfigured::missingCredentials('google_places'),
            new TransientProviderError('google_places: http_503'),
        ];

        foreach ($failures as $failure) {
            $provider = $this->mock(BusinessDataProviderInterface::class);
            $provider->shouldReceive('key')->andReturn('google_places');
            $provider->shouldReceive('findBusinesses')->andThrow($failure);

            $this->wizard($owner, $org, ['business' => $business, 'startStep' => 2])
                ->call('discover')
                ->assertOk()
                ->assertSet('discoveryError', __('onboarding.discovery.unavailable'))
                ->assertSee(__('onboarding.discovery.search_again'))
                ->assertDontSee(__('onboarding.discovery.none'))
                ->assertDontSee('google_places')
                ->call('continueWithoutListing')->assertSet('step', 3);
        }
    }

    public function test_discovery_usage_is_attributed_to_the_organization(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $this->makeBusiness($org, $owner);

        $this->assertDatabaseHas('api_usage_logs', ['operation' => 'business.find', 'organization_id' => $org->id, 'scan_id' => null]);
    }
}
