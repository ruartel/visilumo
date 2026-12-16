<?php

namespace Tests\Feature\Scans;

use App\Enums\DataAvailability;
use App\Models\BusinessScore;
use App\Models\Competitor;
use App\Models\CompetitorSnapshot;
use App\Models\Plan;
use App\Models\Scan;
use App\Models\ScanResult;
use App\Models\SearchQuery;
use App\Models\SearchResult;
use App\Modules\Competitors\RelevanceScorer;
use App\Modules\Scoring\ScoreCalculator;
use App\Modules\Scoring\ScoreComparator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesScannableBusinesses;
use Tests\TestCase;

class ScoringAndRetentionTest extends TestCase
{
    use CreatesScannableBusinesses, RefreshDatabase;

    private function scan(): Scan
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $this->actingAs($owner)->post(route('businesses.scans.store', $business));

        return Scan::withoutGlobalScopes()->where('business_id', $business->id)->sole();
    }

    public function test_score_weights_match_the_documented_model(): void
    {
        $this->assertSame(
            ['search' => 30, 'profile_completeness' => 20, 'website_technical' => 20, 'reputation' => 15, 'website_performance' => 10, 'info_consistency' => 5],
            app(ScoreCalculator::class)->weights(),
        );
    }

    public function test_missing_data_is_excluded_and_lowers_coverage_instead_of_scoring_zero(): void
    {
        $scan = $this->scan();
        ScanResult::withoutGlobalScopes()->where('scan_id', $scan->id)->delete();
        SearchQuery::withoutGlobalScopes()->where('scan_id', $scan->id)->delete();

        $result = app(ScoreCalculator::class)->calculate($scan);

        $this->assertSame(0, $result->coverage);
        $this->assertTrue($result->isPartial);
        foreach ($result->categories as $category) {
            $this->assertNull($category->score, $category->category->value.' has no data and must not be 0.');
        }
        $this->assertNull($result->overall);
    }

    public function test_scores_are_compared_only_when_comparable(): void
    {
        $scan = $this->scan();
        $current = BusinessScore::withoutGlobalScopes()->with('breakdowns')->where('scan_id', $scan->id)->sole();
        $comparator = app(ScoreComparator::class);

        $this->assertSame('no_previous', $comparator->compare($current, null)['reason']);

        $older = $current->replicate();
        $older->version = 'v1';
        $this->assertSame('version_changed', $comparator->compare($current, $older)['reason']);

        $older->version = $current->version;
        $older->is_partial = true;
        $this->assertSame('low_coverage', $comparator->compare($current, $older)['reason']);
    }

    public function test_competitor_relevance_needs_at_least_two_known_factors(): void
    {
        $scorer = app(RelevanceScorer::class);
        $base = ['business_category' => 'מרפאת שיניים', 'candidate_categories' => [], 'business_services' => [], 'service_keyword_hits' => null,
            'service_keywords' => 0, 'distance_km' => null, 'same_area' => null, 'keyword_appearances' => null, 'keywords_checked' => 0];

        $this->assertNull($scorer->score(['keyword_appearances' => 3, 'keywords_checked' => 3] + $base)['score'], 'One factor is not enough.');

        $two = $scorer->score(['keyword_appearances' => 3, 'keywords_checked' => 3, 'distance_km' => 0.5, 'same_area' => true] + $base);
        $this->assertSame(100, $two['score']);
        $this->assertNull($two['factors']['category']['points'], 'Unknown factors are reported as unknown, not zero.');
    }

    public function test_retention_clears_expired_provider_content_and_old_raw_data(): void
    {
        $scan = $this->scan();
        $result = ScanResult::withoutGlobalScopes()->where('scan_id', $scan->id)->whereNotNull('value')->firstOrFail();
        $result->forceFill(['expires_at' => now()->subMinute(), 'source_url' => 'https://maps.example.com/x'])->save();
        $this->assertGreaterThan(0, SearchResult::withoutGlobalScopes()->count());

        $this->artisan('visilumo:prune')->assertSuccessful();

        $result->refresh();
        $this->assertNull($result->value);
        $this->assertNull($result->source_url);
        $this->assertSame(DataAvailability::Stale, $result->availability);
        $this->assertGreaterThan(0, SearchResult::withoutGlobalScopes()->count(), 'Recent raw results are kept.');

        $this->travel(181)->days();
        $this->artisan('visilumo:prune')->assertSuccessful();
        $this->assertSame(0, SearchResult::withoutGlobalScopes()->count());
        $this->assertSame(1, BusinessScore::withoutGlobalScopes()->count(), 'Scores (aggregates) are kept for history.');
    }

    public function test_expired_competitor_listing_content_is_cleared(): void
    {
        $scan = $this->scan();
        $competitor = Competitor::withoutGlobalScopes()->where('business_id', $scan->business_id)->firstOrFail();
        $snapshot = new CompetitorSnapshot([
            'competitor_id' => $competitor->id, 'business_id' => $scan->business_id, 'scan_id' => $scan->id,
            'rating' => 4.5, 'review_count' => 10, 'provenance' => 'verified', 'collected_at' => now(),
            'provider_data_expires_at' => now()->subMinute(),
        ]);
        $snapshot->organization_id = $scan->organization_id;
        $snapshot->save();

        $this->artisan('visilumo:prune')->assertSuccessful();

        $snapshot->refresh();
        $this->assertNull($snapshot->rating);
        $this->assertNull($snapshot->review_count);
    }
}
