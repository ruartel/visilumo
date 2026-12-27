<?php

namespace Tests\Feature\Discovery;

use App\Enums\DataProvenance;
use App\Enums\OrganizationRole;
use App\Livewire\BusinessOnboarding;
use App\Models\Business;
use App\Models\Plan;
use App\Models\ProviderSetting;
use App\Modules\Discovery\BusinessDiscoveryService;
use App\Modules\Discovery\Exceptions\DiscoveryUnavailable;
use App\Modules\Discovery\ListingQueryParser;
use App\Modules\Integrations\Contracts\BusinessDataProviderInterface;
use App\Modules\Integrations\Data\BusinessLookup;
use App\Modules\Integrations\Data\BusinessProfile;
use App\Modules\Integrations\Providers\GooglePlacesBusinessDataProvider;
use App\Modules\Security\UrlSafetyValidator;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesScannableBusinesses;
use Tests\TestCase;

class ListingSearchTest extends TestCase
{
    use CreatesScannableBusinesses, RefreshDatabase;

    private const PLACE_ID = 'ChIJN1t_tDeuEmsRUsoyG83frY4';

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->app->instance(UrlSafetyValidator::class, new UrlSafetyValidator(fn () => ['93.184.216.34']));
    }

    private function profile(string $id, string $name, ?string $phone = null, string $address = 'תל אביב'): BusinessProfile
    {
        return new BusinessProfile(providerId: $id, name: $name, provider: 'google_places', provenance: DataProvenance::Verified, address: $address, phone: $phone);
    }

    private function provider(): MockInterface
    {
        config(['visilumo.providers.business_data' => 'google_places']);
        $mock = $this->mock(BusinessDataProviderInterface::class);
        $mock->shouldReceive('key')->andReturn('google_places');

        return $mock;
    }

    private function wizard($user, $org, Business $business)
    {
        app(TenantContext::class)->set($org);

        return Livewire::actingAs($user)->test(BusinessOnboarding::class, ['business' => $business, 'startStep' => 2]);
    }

    /** @return array<string, array{0: string, 1: ?string, 2: ?string, 3: ?float}> input, place ID, text, latitude */
    public static function inputs(): array
    {
        $pin = '/@32.05,34.75,17z/data=!3m1!4b1!4m6!3m5!1s0x151d:0xabc!8m2!3d32.0611!4d34.7722';

        return [
            'free text' => ['  אלטור   תל אביב ', null, 'אלטור תל אביב', null],
            'phone' => ['04-1234567', null, '04-1234567', null],
            'place id' => [self::PLACE_ID, self::PLACE_ID, null, null],
            'maps link with name and pin' => ['https://www.google.com/maps/place/Altor+Ltd'.$pin, null, 'Altor Ltd', 32.0611],
            'maps link with place id' => ['https://www.google.co.il/maps/place/Altor'.$pin.'!16s%2Fg%2F11x!19s'.self::PLACE_ID.'?entry=ttu', self::PLACE_ID, null, null],
            'encoded hebrew name' => ['https://www.google.com/maps/place/'.rawurlencode('אלטור').'/@32.1,34.8,17z', null, 'אלטור', 32.1],
            'query_place_id' => ['https://www.google.com/maps/search/?api=1&query=x&query_place_id='.self::PLACE_ID, self::PLACE_ID, null, null],
            'consent page' => ['https://consent.google.com/m?continue='.rawurlencode('https://www.google.com/maps/place/Altor/@32.1,34.8,17z'), null, 'Altor', 32.1],
        ];
    }

    #[DataProvider('inputs')]
    public function test_search_input_is_understood(string $input, ?string $placeId, ?string $text, ?float $latitude): void
    {
        $query = app(ListingQueryParser::class)->parse($input);

        $this->assertSame([$placeId, $text, $latitude], [$query->placeId, $query->text, $query->latitude]);
    }

    public function test_short_link_is_resolved_without_requesting_the_google_page(): void
    {
        Http::fake(['maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'https://www.google.com/maps/place/Altor/@32.1,34.8,17z'])]);

        $this->assertSame('Altor', app(ListingQueryParser::class)->parse('Altor https://maps.app.goo.gl/AbC123?g_st=ic')->text);
        Http::assertSentCount(1);
    }

    #[DataProvider('unusableLinks')]
    public function test_links_that_do_not_identify_a_place_are_rejected_without_a_request(string $url): void
    {
        $this->expectException(DiscoveryUnavailable::class);
        app(ListingQueryParser::class)->parse($url);
    }

    public static function unusableLinks(): array
    {
        return [
            'other site' => ['https://example.com/maps/place/Altor'],
            'lookalike host' => ['https://google.com.evil.example/maps/place/Altor'],
            'internal address' => ['http://169.254.169.254/latest'],
            'coordinates only' => ['https://www.google.com/maps/@32.1,34.8,17z'],
        ];
    }

    public function test_short_link_redirecting_elsewhere_is_rejected(): void
    {
        Http::fake(['maps.app.goo.gl/*' => Http::response('', 302, ['Location' => 'http://169.254.169.254/latest'])]);

        try {
            app(ListingQueryParser::class)->parse('https://maps.app.goo.gl/x');
            $this->fail('Expected rejection.');
        } catch (DiscoveryUnavailable) {
            Http::assertSentCount(1);
        }
    }

    public function test_automatic_search_hides_unrelated_places_and_falls_back_to_the_phone(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner, linkListing: false);
        $queries = [];
        $this->provider()->shouldReceive('findBusinesses')->andReturnUsing(function (BusinessLookup $l) use (&$queries) {
            $queries[] = [$l->name, $l->city];

            return str_starts_with($l->name, '+') ? [$this->profile('right_place', 'Or Dental', '+972 4-123-4567')] : [$this->profile('unrelated', 'מוסך הצפון')];
        });

        $this->wizard($owner, $org, $business)->call('discover')
            ->assertSee('Or Dental')->assertDontSee('מוסך הצפון');
        $this->assertSame([[$business->name, 'חיפה'], ['+97241234567', null]], $queries);
    }

    public function test_only_unrelated_results_point_the_user_to_the_search_box(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner, linkListing: false);
        $this->provider()->shouldReceive('findBusinesses')->andReturn([$this->profile('unrelated', 'מוסך הצפון')]);

        $this->wizard($owner, $org, $business)->call('discover')->assertSee(__('onboarding.discovery.none_automatic'))->assertDontSee('מוסך הצפון');
    }

    public function test_user_can_search_by_text_or_link_and_select_any_result(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner, linkListing: false);
        $provider = $this->provider();
        $provider->shouldReceive('findBusinesses')->once()->withArgs(fn (BusinessLookup $l) => $l->name === 'שם אחר לגמרי' && $l->city === null)
            ->andReturn([$this->profile('typed', 'שם אחר לגמרי')]);
        $provider->shouldReceive('getBusiness')->once()->with(self::PLACE_ID, 'he')->andReturn($this->profile(self::PLACE_ID, 'העסק שלי'));

        $wizard = $this->wizard($owner, $org, $business)
            ->set('listingQuery', '')->call('searchListing')->assertHasErrors('listingQuery')
            ->set('listingQuery', 'שם אחר לגמרי')->call('searchListing')->assertHasNoErrors()->assertSee('google.com/maps/search', false)
            ->set('listingQuery', 'https://www.google.com/maps/search/?api=1&query=x&query_place_id='.self::PLACE_ID)->call('searchListing')
            ->assertSee('העסק שלי')->assertDontSee('typed');

        $wizard->call('selectCandidate', $business->discoveryCandidates()->withoutGlobalScopes()->sole()->id)->assertSet('step', 3);
        $this->assertSame(self::PLACE_ID, $business->fresh()->linkedListingId());

        $wizard->set('listingQuery', 'https://example.com/x')->call('searchListing')->assertSet('discoveryError', __('onboarding.discovery.link_not_recognized'));
    }

    public function test_viewer_and_other_tenants_cannot_search(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        [$other, $otherOrg] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner, linkListing: false);

        $this->wizard($this->addMember($org, OrganizationRole::Viewer), $org, $business)->assertForbidden();
        $this->wizard($other, $otherOrg, $business)->assertForbidden();

        $member = $this->addMember($org, OrganizationRole::Member);
        $wizard = $this->wizard($member, $org, $business)->set('listingQuery', 'abc');
        $member->organizations()->detach($org);
        $member->unsetRelations();
        $wizard->call('searchListing')->assertNotFound();
    }

    public function test_demo_listings_are_labelled_and_never_offered_or_counted_in_production(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $this->assertNotNull($business->linkedListingId());
        $this->wizard($owner, $org, $business)->assertSee(__('onboarding.discovery.demo'))->assertSee(__('onboarding.discovery.this_is_mine'));

        $this->app->detectEnvironment(fn () => 'production');
        $this->assertNull($business->linkedListingId());
        $this->assertNull($business->selectedCandidate());
        $this->wizard($owner, $org, $business)->assertDontSee(__('onboarding.discovery.this_is_mine'))
            ->call('discover')->assertSet('discoveryError', __('onboarding.discovery.unavailable'));
        $this->app->detectEnvironment(fn () => 'testing');
    }

    public function test_demo_leftovers_are_not_shown_after_switching_to_google(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $this->provider();

        $this->assertNull($business->linkedListingId());
        $this->assertSame(0, app(BusinessDiscoveryService::class)->candidates($business)->count());
        $this->wizard($owner, $org, $business)->assertSet('discovered', false)->assertDontSee(__('onboarding.discovery.this_is_mine'));
    }

    public function test_google_request_includes_service_area_businesses_and_location_bias_but_no_street(): void
    {
        config(['visilumo.paid_apis_enabled' => true, 'visilumo.credentials.google_places.api_key' => 'k']);
        ProviderSetting::create(['provider' => 'google_places', 'is_enabled' => true]);
        Http::fake(['places.googleapis.com/*' => Http::response([])]);

        app(GooglePlacesBusinessDataProvider::class)->findBusinesses(new BusinessLookup('אלטור', 'חיפה', address: 'הרצל 1', latitude: 32.1, longitude: 34.8, radiusMeters: 500));

        Http::assertSent(fn (Request $r) => $r['textQuery'] === 'אלטור חיפה' && $r['regionCode'] === 'IL' && $r['languageCode'] === 'he'
            && $r['includePureServiceAreaBusinesses'] === true
            && $r['locationBias']['circle'] == ['center' => ['latitude' => 32.1, 'longitude' => 34.8], 'radius' => 500.0]);
    }
}
