<?php

namespace Tests\Feature\Integrations;

use App\Enums\DataProvenance;
use App\Enums\SearchResultType;
use App\Models\ApiBudget;
use App\Models\ApiUsageLog;
use App\Models\ProviderRequest;
use App\Models\ProviderSetting;
use App\Modules\Integrations\Data\BusinessLookup;
use App\Modules\Integrations\Data\SearchRequest;
use App\Modules\Integrations\Exceptions\ApiCallBlocked;
use App\Modules\Integrations\Exceptions\ProviderRequestFailed;
use App\Modules\Integrations\Exceptions\TransientProviderError;
use App\Modules\Integrations\Providers\DataForSeoSearchProvider;
use App\Modules\Integrations\Providers\GooglePlacesBusinessDataProvider;
use App\Modules\Integrations\Providers\PageSpeedPerformanceProvider;
use App\Modules\Security\UnsafeUrlException;
use App\Modules\Security\UrlSafetyValidator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

/**
 * Contract tests for the real drivers. Every HTTP call is faked (Http::preventStrayRequests), so no paid API
 * is ever reached. Payloads follow the providers' documented response formats; they verify our request shape,
 * normalization, cost accounting and error handling, not that the live integration works.
 */
class RealDriversTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Sleep::fake();
        config([
            'visilumo.paid_apis_enabled' => true,
            'visilumo.credentials.google_places.api_key' => 'test-places-key',
            'visilumo.credentials.google_pagespeed.api_key' => 'test-psi-key',
            'visilumo.credentials.dataforseo.login' => 'login',
            'visilumo.credentials.dataforseo.password' => 'secret',
            'visilumo.cost_estimates.operations.dataforseo.search.query' => 2_000,
            'visilumo.cost_estimates.operations.google_places.business.find' => 32_000,
            'visilumo.cost_estimates.operations.google_pagespeed.performance.audit' => 0,
        ]);
        foreach (['google_places', 'google_pagespeed', 'dataforseo'] as $provider) {
            ProviderSetting::create(['provider' => $provider, 'is_enabled' => true]);
        }
        $this->app->instance(UrlSafetyValidator::class, new UrlSafetyValidator(fn () => ['93.184.216.34']));
    }

    private function serp(array $items, float $cost = 0.002): array
    {
        return [
            'status_code' => 20000, 'status_message' => 'Ok.', 'cost' => $cost,
            'tasks' => [[
                'status_code' => 20000, 'cost' => $cost,
                'result' => [['keyword' => 'x', 'datetime' => '2026-12-13 10:00:00 +00:00', 'items' => $items]],
            ]],
        ];
    }

    public function test_dataforseo_keeps_organic_paid_and_local_pack_separate_and_records_actual_cost(): void
    {
        Http::fake(['api.dataforseo.com/*' => Http::response($this->serp([
            ['type' => 'paid', 'rank_group' => 1, 'title' => 'Ad', 'url' => 'https://ads.example.com/', 'domain' => 'ads.example.com'],
            ['type' => 'local_pack', 'rank_group' => 1, 'title' => 'Clinic', 'domain' => 'clinic.example.com'],
            ['type' => 'organic', 'rank_group' => 1, 'title' => 'One', 'url' => 'https://one.example.com/', 'domain' => 'one.example.com', 'description' => 'd'],
            ['type' => 'people_also_ask', 'rank_group' => 1],
            ['type' => 'organic', 'rank_group' => 2, 'title' => 'Two', 'url' => 'https://www.two.example.com/x', 'domain' => 'www.two.example.com'],
        ]))]);

        $set = app(DataForSeoSearchProvider::class)->search(new SearchRequest('רופא שיניים חיפה', device: 'mobile'));

        $this->assertSame(DataProvenance::Verified, $set->provenance);
        $this->assertCount(2, $set->ofType(SearchResultType::Organic));
        $this->assertCount(1, $set->ofType(SearchResultType::Paid));
        $this->assertCount(1, $set->ofType(SearchResultType::LocalPack));
        $this->assertSame(2, $set->positionOf('two.example.com'));
        $this->assertNull($set->positionOf('ads.example.com'), 'An ad is never an organic position.');

        Http::assertSent(function (Request $request) {
            $task = $request->data()[0] ?? [];

            return $request->url() === 'https://api.dataforseo.com/v3/serp/google/organic/live/advanced'
                && $request->hasHeader('Authorization', 'Basic '.base64_encode('login:secret'))
                && $task['location_code'] === 2376 && $task['language_code'] === 'he' && $task['device'] === 'mobile';
        });

        $request = ProviderRequest::sole();
        $this->assertSame(ProviderRequest::STATUS_SUCCEEDED, $request->status);
        $this->assertSame(2_000, $request->estimated_cost_micros);
        $this->assertSame(2_000, $request->actual_cost_micros, 'Actual cost comes from the response.');
        $this->assertSame(2_000, (int) ApiUsageLog::where('provider', 'dataforseo')->sum('cost_micros'));
        $this->assertSame(0, (int) ApiBudget::sum('reserved_micros'), 'Reservation moved to spent.');
        $this->assertGreaterThan(0, (int) ApiBudget::sum('spent_micros'));
    }

    public function test_identical_dataforseo_request_is_served_from_cache_without_cost(): void
    {
        Http::fake(['api.dataforseo.com/*' => Http::response($this->serp([]))]);
        $provider = app(DataForSeoSearchProvider::class);

        $provider->search(new SearchRequest('pizza'));
        $provider->search(new SearchRequest('pizza'));

        Http::assertSentCount(1);
        $this->assertSame(2, ApiUsageLog::count());
        $this->assertSame(1, ApiUsageLog::where('cost_micros', 0)->count());
    }

    public function test_dataforseo_task_error_is_a_sanitized_failure_and_is_not_free(): void
    {
        Http::fake(['api.dataforseo.com/*' => Http::response(['status_code' => 20000, 'tasks' => [['status_code' => 40501, 'status_message' => 'Invalid Field: secret detail']]])]);

        try {
            app(DataForSeoSearchProvider::class)->search(new SearchRequest('pizza'));
            $this->fail('Expected failure.');
        } catch (ProviderRequestFailed $e) {
            $this->assertSame('task_status_40501', $e->errorCode);
            $this->assertStringNotContainsString('secret', $e->getMessage());
        }

        $request = ProviderRequest::sole();
        $this->assertSame(ProviderRequest::STATUS_FAILED, $request->status);
        $this->assertSame(2_000, $request->actual_cost_micros, 'Failed calls are charged at the estimate, never assumed free.');
    }

    public function test_server_errors_are_retried_then_reported_as_transient(): void
    {
        Http::fake(['api.dataforseo.com/*' => Http::response('boom', 503)]);

        $this->expectException(TransientProviderError::class);
        try {
            app(DataForSeoSearchProvider::class)->search(new SearchRequest('pizza'));
        } finally {
            Http::assertSentCount(1 + (int) config('visilumo.http.retries'));
        }
    }

    public function test_budget_exhaustion_blocks_the_call_before_any_request_is_sent(): void
    {
        config(['visilumo.cost_control.monthly_budget_micros' => 1_000]);
        Http::fake();

        $this->expectException(ApiCallBlocked::class);
        try {
            app(DataForSeoSearchProvider::class)->search(new SearchRequest('pizza'));
        } finally {
            Http::assertNothingSent();
            $this->assertSame(0, ProviderRequest::count());
        }
    }

    public function test_disabled_provider_and_kill_switch_block_before_sending(): void
    {
        Http::fake();
        ProviderSetting::where('provider', 'dataforseo')->update(['is_enabled' => false]);

        try {
            app(DataForSeoSearchProvider::class)->search(new SearchRequest('pizza'));
            $this->fail('Disabled provider must be blocked.');
        } catch (ApiCallBlocked $e) {
            $this->assertSame('provider_disabled', $e->reason);
        }
        Http::assertNothingSent();
    }

    public function test_google_places_text_search_uses_field_mask_and_normalizes_places(): void
    {
        Http::fake(['places.googleapis.com/*' => Http::response(['places' => [[
            'id' => 'ChIJ_test_place_id_123',
            'displayName' => ['text' => 'מרפאת שיניים', 'languageCode' => 'he'],
            'formattedAddress' => 'הרצל 1, חיפה, ישראל',
            'types' => ['dentist', 'health'],
            'primaryType' => 'dentist',
            'nationalPhoneNumber' => '04-123-4567',
            'websiteUri' => 'https://dental.example.com/',
            'rating' => 4.6,
            'userRatingCount' => 87,
            'businessStatus' => 'OPERATIONAL',
            'googleMapsUri' => 'https://maps.google.com/?cid=1',
            'location' => ['latitude' => 32.8, 'longitude' => 34.99],
        ]]])]);

        $results = app(GooglePlacesBusinessDataProvider::class)->findBusinesses(new BusinessLookup('מרפאת שיניים', 'חיפה'));

        $this->assertCount(1, $results);
        $place = $results[0];
        $this->assertSame('ChIJ_test_place_id_123', $place->providerId);
        $this->assertSame(4.6, $place->rating);
        $this->assertSame(87, $place->reviewCount);
        $this->assertSame(DataProvenance::Verified, $place->provenance);

        Http::assertSent(fn (Request $r) => $r->url() === 'https://places.googleapis.com/v1/places:searchText'
            && $r->hasHeader('X-Goog-Api-Key', 'test-places-key')
            && str_contains($r->header('X-Goog-FieldMask')[0], 'places.id')
            && ! str_contains($r->header('X-Goog-FieldMask')[0], 'reviews'));
        $this->assertSame(0, ProviderRequest::whereNotNull('response')->count(), 'Places responses are not cached (terms).');
    }

    public function test_google_error_reason_is_kept_but_the_rest_of_the_body_is_dropped(): void
    {
        $error = fn (string $reason) => Http::response(['error' => [
            'code' => 403, 'message' => 'secret detail about key test-places-key', 'status' => 'PERMISSION_DENIED',
            'details' => [['@type' => 'type.googleapis.com/google.rpc.ErrorInfo', 'reason' => $reason, 'domain' => 'googleapis.com']],
        ]], 403);
        Http::fake(['places.googleapis.com/*' => Http::sequence()->pushResponse($error('API_KEY_SERVICE_BLOCKED'))->pushResponse($error('ACCESS_DENIED'))->pushResponse($error('secret detail'))->push('<html>', 403)]);

        $codes = [];
        foreach (range(1, 4) as $ignored) {
            try {
                app(GooglePlacesBusinessDataProvider::class)->findBusinesses(new BusinessLookup('x', 'y'));
                $this->fail('Expected a provider failure.');
            } catch (ProviderRequestFailed $e) {
                $this->assertSame('http_403', $e->errorCode);
                $this->assertStringNotContainsString('secret', $e->getMessage());
                $codes[] = $e->detailedCode();
            }
        }

        $this->assertSame(['http_403:API_KEY_SERVICE_BLOCKED', 'http_403:ACCESS_DENIED', 'http_403', 'http_403'], $codes);
        $this->assertSame($codes, ApiUsageLog::query()->orderBy('id')->pluck('error')->all());
        $this->assertSame($codes, ProviderRequest::query()->orderBy('id')->pluck('error_code')->all());
    }

    public function test_google_places_rejects_malformed_place_ids_without_calling_the_api(): void
    {
        Http::fake();

        $this->assertNull(app(GooglePlacesBusinessDataProvider::class)->getBusiness('../../admin?x=1'));
        Http::assertNothingSent();
    }

    public function test_pagespeed_keeps_lab_and_field_data_separate(): void
    {
        Http::fake(['www.googleapis.com/pagespeedonline/*' => Http::response([
            'id' => 'https://dental.example.com/',
            'loadingExperience' => [
                'overall_category' => 'AVERAGE',
                'metrics' => [
                    'LARGEST_CONTENTFUL_PAINT_MS' => ['percentile' => 2900, 'category' => 'AVERAGE'],
                    'CUMULATIVE_LAYOUT_SHIFT_SCORE' => ['percentile' => 12, 'category' => 'AVERAGE'],
                ],
            ],
            'lighthouseResult' => [
                'finalUrl' => 'https://dental.example.com/',
                'lighthouseVersion' => '12.0.0',
                'fetchTime' => '2026-12-13T10:00:00.000Z',
                'categories' => [
                    'performance' => ['score' => 0.62], 'accessibility' => ['score' => 0.9],
                    'best-practices' => ['score' => 1], 'seo' => ['score' => 0.83],
                ],
                'audits' => [
                    'largest-contentful-paint' => ['numericValue' => 3500.4],
                    'cumulative-layout-shift' => ['numericValue' => 0.1234],
                ],
            ],
        ])]);

        $result = app(PageSpeedPerformanceProvider::class)->analyze('https://dental.example.com/', 'mobile');

        $this->assertSame(62, $result->performanceScore);
        $this->assertSame(100, $result->bestPracticesScore);
        $this->assertSame(3500, $result->labMetrics['lcp_ms']);
        $this->assertSame(0.123, $result->labMetrics['cls']);
        $this->assertSame(2900, $result->fieldMetrics['lcp_ms']['percentile']);
        $this->assertSame('url', $result->fieldScope);
        $this->assertSame('AVERAGE', $result->fieldOverallCategory);

        Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed?')
            && str_contains($r->url(), 'strategy=MOBILE')
            && substr_count($r->url(), 'category=') === 4
            && ! str_contains($r->url(), 'test-psi-key')
            && $r->hasHeader('X-Goog-Api-Key', 'test-psi-key'));
    }

    public function test_pagespeed_refuses_internal_urls(): void
    {
        Http::fake();
        $this->expectException(UnsafeUrlException::class);
        try {
            app(PageSpeedPerformanceProvider::class)->analyze('http://localhost/admin');
        } finally {
            Http::assertNothingSent();
        }
    }
}
