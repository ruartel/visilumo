<?php

namespace Tests\Feature\Scans;

use App\Enums\CompetitorStatus;
use App\Enums\Feature;
use App\Enums\OrganizationRole;
use App\Enums\ScanStatus;
use App\Enums\ScanStepStatus;
use App\Livewire\ScanProgress;
use App\Models\ApiUsageLog;
use App\Models\BusinessScore;
use App\Models\Competitor;
use App\Models\Plan;
use App\Models\ProviderSetting;
use App\Models\Scan;
use App\Models\User;
use App\Modules\Billing\EntitlementService;
use App\Modules\Integrations\Contracts\SearchProviderInterface;
use App\Modules\Integrations\Data\SearchQuery;
use App\Modules\Integrations\Data\SearchResultSet;
use App\Modules\Integrations\Exceptions\TransientProviderError;
use App\Modules\Scans\Exceptions\ScanBudgetUnavailable;
use App\Modules\Scans\Jobs\RunScanJob;
use App\Modules\Scans\ScanBudget;
use App\Modules\Scans\ScanComparator;
use App\Modules\Scans\ScanRunner;
use App\Modules\Scans\ScanService;
use App\Modules\Settings\SystemSettings;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\CreatesScannableBusinesses;
use Tests\TestCase;

class ScanEngineTest extends TestCase
{
    use CreatesScannableBusinesses, RefreshDatabase;

    private function step(Scan $scan, string $key)
    {
        return $scan->steps()->withoutGlobalScopes()->where('step', $key)->sole();
    }

    public function test_full_scan_runs_all_steps_scores_and_records_history(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);

        $response = $this->actingAs($owner)->post(route('businesses.scans.store', $business));

        $scan = Scan::withoutGlobalScopes()->where('business_id', $business->id)->sole();
        $response->assertRedirect(route('businesses.scans.show', [$business, $scan]));

        $this->assertSame(ScanStatus::Completed, $scan->status);
        $this->assertSame(100, $scan->progress);
        $this->assertNull($scan->active_lock, 'Lock released.');
        $this->assertSame(0, $scan->reserved_cost_micros, 'Reservation released.');
        foreach (['business_profile', 'search_visibility', 'website_audit', 'competitor_discovery', 'scoring'] as $key) {
            $this->assertSame(ScanStepStatus::Completed, $this->step($scan, $key)->status, $key);
        }

        $this->assertNotNull($scan->score);
        $this->assertSame(100, $scan->score_breakdown['coverage']);
        $this->assertTrue($scan->score_breakdown['simulated'], 'Fake data is labelled simulated.');
        $this->assertSame(3, $scan->keywordResults()->withoutGlobalScopes()->count());
        $this->assertNotNull($scan->websiteAudit()->withoutGlobalScopes()->first());
        $this->assertSame($scan->score, $business->fresh()->latest_score);
        $this->assertSame(1, BusinessScore::withoutGlobalScopes()->where('scan_id', $scan->id)->count());

        // Usage rows made during the scan are attributed to it.
        $this->assertGreaterThan(0, ApiUsageLog::query()->where('scan_id', $scan->id)->where('organization_id', $org->id)->count());

        // Quotas: one scan + one website audit.
        $entitlements = app(EntitlementService::class);
        $this->assertSame(1, $entitlements->usage($org, Feature::MonthlyScans));
        $this->assertSame(1, $entitlements->usage($org, Feature::MonthlyWebsiteAudits));

        // Competitors are suggested, never tracked automatically.
        $this->assertGreaterThan(0, Competitor::withoutGlobalScopes()->where('discovered_in_scan_id', $scan->id)->count());
        $this->assertSame(0, Competitor::withoutGlobalScopes()->where('discovered_in_scan_id', $scan->id)->where('status', '!=', CompetitorStatus::Suggested->value)->count());

        $this->actingAs($owner)->get(route('businesses.scans.show', [$business, $scan]))
            ->assertOk()
            ->assertSee(__('scans.visibility_score'))
            ->assertSee(__('scans.simulated_notice'));
        $this->actingAs($owner)->get(route('businesses.scans.index', $business))->assertOk();
        $this->actingAs($owner)->get(route('businesses.show', $business))->assertOk()->assertSee((string) $scan->score);
    }

    public function test_identical_scan_on_the_same_day_is_deduplicated(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);

        $this->actingAs($owner)->post(route('businesses.scans.store', $business));
        $this->actingAs($owner)->post(route('businesses.scans.store', $business))->assertSessionHas('status', __('scans.deduplicated'));

        $this->assertSame(1, Scan::withoutGlobalScopes()->where('business_id', $business->id)->count());
        $this->assertSame(1, app(EntitlementService::class)->usage($org, Feature::MonthlyScans));
    }

    public function test_a_second_scan_cannot_start_while_one_is_active(): void
    {
        Queue::fake();
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);

        $this->actingAs($owner)->post(route('businesses.scans.store', $business));
        $active = Scan::withoutGlobalScopes()->where('business_id', $business->id)->sole();
        $this->assertSame(ScanStatus::Pending, $active->status);
        Queue::assertPushed(RunScanJob::class, fn ($job) => $job->scanId === $active->id);

        $this->actingAs($owner)->post(route('businesses.scans.store', $business))
            ->assertRedirect(route('businesses.scans.show', [$business, $active]));

        $this->assertSame(1, Scan::withoutGlobalScopes()->where('business_id', $business->id)->count());
        $this->assertSame(1, app(EntitlementService::class)->usage($org, Feature::MonthlyScans));
    }

    public function test_monthly_scan_quota_is_enforced(): void
    {
        [$owner, $org] = $this->createTenant(Plan::FREE); // 1 scan per month
        $business = $this->makeBusiness($org, $owner);

        $this->actingAs($owner)->post(route('businesses.scans.store', $business));
        // Change inputs so the second request is not a duplicate.
        $business->forceFill(['website_url' => 'https://other.example.com'])->save();

        $this->actingAs($owner)->post(route('businesses.scans.store', $business))->assertSessionHas('error');
        $this->assertSame(1, Scan::withoutGlobalScopes()->where('business_id', $business->id)->count());
    }

    public function test_plan_and_data_gaps_skip_steps_honestly(): void
    {
        [$owner, $org] = $this->createTenant(Plan::FREE); // no competitor monitoring
        $business = $this->makeBusiness($org, $owner, website: null, linkListing: false);

        $this->actingAs($owner)->post(route('businesses.scans.store', $business));
        $scan = Scan::withoutGlobalScopes()->where('business_id', $business->id)->sole();

        $this->assertSame(ScanStatus::Completed, $scan->status);
        $this->assertSame('no_listing', $this->step($scan, 'business_profile')->reason);
        $this->assertSame('no_website', $this->step($scan, 'website_audit')->reason);
        $this->assertSame('not_in_plan', $this->step($scan, 'competitor_discovery')->reason);

        $components = $scan->score_breakdown['components'];
        $this->assertNull($components['listing']['value'], 'No listing = missing, never estimated.');
        $this->assertSame(0, $components['website']['value'], 'Declared no website = measured 0.');
        $this->assertSame(0, $scan->keywordResults()->withoutGlobalScopes()->whereNotNull('position')->count(), 'Without a website no position is claimed.');
        $this->assertSame(0, app(EntitlementService::class)->usage($org, Feature::MonthlyWebsiteAudits));
    }

    public function test_website_quota_exhausted_skips_only_the_website_step(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $entitlements = app(EntitlementService::class);
        $entitlements->consume($org, Feature::MonthlyWebsiteAudits, 4);

        $this->actingAs($owner)->post(route('businesses.scans.store', $business));
        $scan = Scan::withoutGlobalScopes()->where('business_id', $business->id)->sole();

        $this->assertSame('quota_exhausted', $this->step($scan, 'website_audit')->reason);
        $this->assertSame(ScanStatus::Completed, $scan->status);
        $this->assertSame('missing', $scan->score_breakdown['components']['website']['status']);
    }

    public function test_failed_step_yields_partial_scan_without_leaking_error_details(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $this->app->instance(SearchProviderInterface::class, new class implements SearchProviderInterface
        {
            public function key(): string
            {
                return 'fake_broken';
            }

            public function search(SearchQuery $query): SearchResultSet
            {
                throw new RuntimeException('secret-token-in-message');
            }
        });

        $this->actingAs($owner)->post(route('businesses.scans.store', $business));
        $scan = Scan::withoutGlobalScopes()->where('business_id', $business->id)->sole();

        $this->assertSame(ScanStatus::Partial, $scan->status);
        $step = $this->step($scan, 'search_visibility');
        $this->assertSame(ScanStepStatus::Failed, $step->status);
        $this->assertSame('RuntimeException', $step->error);
        $this->assertSame(1, app(EntitlementService::class)->usage($org, Feature::MonthlyScans), 'Partial results keep the quota.');
    }

    public function test_transient_errors_are_retried_and_a_dead_job_refunds_quota(): void
    {
        Queue::fake();
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $this->actingAs($owner)->post(route('businesses.scans.store', $business));
        $scan = Scan::withoutGlobalScopes()->where('business_id', $business->id)->sole();

        $this->app->instance(SearchProviderInterface::class, new class implements SearchProviderInterface
        {
            public function key(): string
            {
                return 'fake_flaky';
            }

            public function search(SearchQuery $query): SearchResultSet
            {
                throw new TransientProviderError('429');
            }
        });

        try {
            app(ScanRunner::class)->run($scan->id);
            $this->fail('Transient error must bubble up so the queue retries with backoff.');
        } catch (TransientProviderError) {
        }

        $this->assertSame(ScanStepStatus::Pending, $this->step($scan, 'search_visibility')->status);
        $this->assertSame(ScanStepStatus::Completed, $this->step($scan, 'business_profile')->status, 'Finished steps are kept for the retry.');

        (new RunScanJob($scan->id))->failed(new TransientProviderError('429'));

        $scan->refresh();
        $this->assertSame(ScanStatus::Failed, $scan->status);
        $this->assertNull($scan->active_lock);
        $this->assertSame(0, app(EntitlementService::class)->usage($org, Feature::MonthlyScans), 'Quota refunded.');
    }

    public function test_budget_reservation_respects_kill_switch_and_daily_budget(): void
    {
        $budget = app(ScanBudget::class);
        $settings = app(SystemSettings::class);

        $this->assertSame(0, $budget->unitCost('fake_search', 'search.query'));
        $this->assertSame(50_000, $budget->unitCost('serp_x', 'search.query'), 'Unknown prices are never treated as free.');
        ProviderSetting::create(['provider' => 'serp_x', 'is_enabled' => true, 'options' => ['unit_costs' => ['search.query' => 2_000]]]);
        $this->assertSame(2_000, $budget->unitCost('serp_x', 'search.query'));
        $this->assertSame(10_000, $budget->estimate([['serp_x', 'search.query', 5], ['fake_search', 'search.query', 5]]));

        $budget->assertCanReserve(0); // free scans always pass

        $settings->set(SystemSettings::DAILY_API_BUDGET_MICROS, 100_000);
        $budget->assertCanReserve(100_000);
        try {
            $budget->assertCanReserve(100_001);
            $this->fail('Over budget must be refused.');
        } catch (ScanBudgetUnavailable $e) {
            $this->assertSame('daily_budget', $e->reason);
        }

        $settings->set(SystemSettings::API_KILL_SWITCH, true);
        try {
            $budget->assertCanReserve(1);
            $this->fail('Kill switch must refuse paid scans.');
        } catch (ScanBudgetUnavailable $e) {
            $this->assertSame('kill_switch', $e->reason);
        }
    }

    public function test_active_reservations_count_against_the_budget(): void
    {
        Queue::fake();
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $this->actingAs($owner)->post(route('businesses.scans.store', $business));
        Scan::withoutGlobalScopes()->where('business_id', $business->id)->update(['reserved_cost_micros' => 90_000]);
        app(SystemSettings::class)->set(SystemSettings::DAILY_API_BUDGET_MICROS, 100_000);

        $this->expectException(ScanBudgetUnavailable::class);
        app(ScanBudget::class)->assertCanReserve(20_000);
    }

    public function test_comparison_with_previous_scan(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $this->actingAs($owner)->post(route('businesses.scans.store', $business));

        $this->travel(1)->days();
        $this->actingAs($owner)->post(route('businesses.scans.store', $business));

        $scans = Scan::withoutGlobalScopes()->where('business_id', $business->id)->orderBy('id')->get();
        $this->assertCount(2, $scans);
        $this->assertSame($scans[0]->id, $scans[1]->previous_scan_id);

        $comparison = app(ScanComparator::class)->compare($scans[1]);
        $this->assertSame(0, $comparison['score']['delta'], 'Deterministic fakes produce the same score.');
        foreach ($comparison['keywords'] as $row) {
            $this->assertContains($row['change'], ['unchanged', 'not_found'], 'Same inputs, same simulated positions.');
        }

        $this->actingAs($owner)->get(route('businesses.scans.show', [$business, $scans[1]]))->assertOk()->assertSee(__('scans.keywords.previous'));
        $this->assertSame(2, BusinessScore::withoutGlobalScopes()->where('business_id', $business->id)->count());
    }

    public function test_viewer_can_view_but_not_start_scans(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $viewer = $this->addMember($org, OrganizationRole::Viewer);
        $business = $this->makeBusiness($org, $owner);
        $scan = app(TenantContext::class)->runAs($org, fn () => app(ScanService::class)->start($business, $owner));

        $this->actingAs($viewer)->post(route('businesses.scans.store', $business))->assertForbidden();
        $this->actingAs($viewer)->get(route('businesses.scans.show', [$business, $scan]))->assertOk()->assertDontSee('/accept', false);
        $this->actingAs($viewer)->get(route('businesses.scans.index', $business))->assertOk();
        $this->assertSame(1, Scan::withoutGlobalScopes()->where('business_id', $business->id)->count());
    }

    public function test_scans_of_another_tenant_are_not_reachable(): void
    {
        [$ownerA, $orgA] = $this->createTenant(Plan::PRO);
        [$ownerB, $orgB] = $this->createTenant(Plan::PRO);
        $own = $this->makeBusiness($orgA, $ownerA);
        $foreign = $this->makeBusiness($orgB, $ownerB);
        $foreignScan = app(TenantContext::class)->runAs($orgB, fn () => app(ScanService::class)->start($foreign, $ownerB));
        app(TenantContext::class)->clear();

        $this->actingAs($ownerA)->get(route('businesses.scans.show', [$foreign, $foreignScan]))->assertNotFound();
        $this->actingAs($ownerA)->get(route('businesses.scans.index', $foreign))->assertNotFound();
        $this->actingAs($ownerA)->post(route('businesses.scans.store', $foreign))->assertNotFound();
        // A foreign scan id under an own business is not found either.
        $this->actingAs($ownerA)->get(route('businesses.scans.show', [$own, $foreignScan]))->assertNotFound();
        // The Livewire component refuses a foreign scan even if mounted directly.
        Livewire::actingAs($ownerA)->test(ScanProgress::class, ['scan' => $foreignScan])->assertForbidden();
    }

    public function test_competitor_suggestions_can_be_accepted_or_dismissed_within_limits(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO); // 5 competitors
        $viewer = $this->addMember($org, OrganizationRole::Viewer);
        $business = $this->makeBusiness($org, $owner);
        $this->actingAs($owner)->post(route('businesses.scans.store', $business));
        $suggestions = Competitor::withoutGlobalScopes()->where('business_id', $business->id)->where('status', 'suggested')->get();
        $this->assertGreaterThanOrEqual(2, $suggestions->count());

        $this->actingAs($viewer)->post(route('businesses.competitors.accept', [$business, $suggestions[0]]))->assertForbidden();

        $this->actingAs($owner)->post(route('businesses.competitors.accept', [$business, $suggestions[0]]))->assertSessionHas('status');
        $this->actingAs($owner)->post(route('businesses.competitors.dismiss', [$business, $suggestions[1]]))->assertSessionHas('status');

        $this->assertSame(CompetitorStatus::Active, $suggestions[0]->fresh()->status);
        $this->assertTrue($suggestions[0]->fresh()->is_active);
        $this->assertSame(CompetitorStatus::Dismissed, $suggestions[1]->fresh()->status);

        // Limit counts only tracked competitors.
        Competitor::withoutGlobalScopes()->where('business_id', $business->id)->where('status', 'suggested')->get()
            ->each(fn ($c) => $this->actingAs($owner)->post(route('businesses.competitors.accept', [$business, $c])));
        $this->assertLessThanOrEqual(5, Competitor::withoutGlobalScopes()->where('business_id', $business->id)->where('status', 'active')->count());
    }

    public function test_competitor_suggestion_of_another_tenant_is_not_reachable(): void
    {
        [$ownerA, $orgA] = $this->createTenant(Plan::PRO);
        [$ownerB, $orgB] = $this->createTenant(Plan::PRO);
        $own = $this->makeBusiness($orgA, $ownerA);
        $foreign = $this->makeBusiness($orgB, $ownerB);
        $this->actingAs($ownerB)->post(route('businesses.scans.store', $foreign));
        $foreignSuggestion = Competitor::withoutGlobalScopes()->where('business_id', $foreign->id)->first();

        $this->actingAs($ownerA)->post(route('businesses.competitors.accept', [$own, $foreignSuggestion]))->assertNotFound();
        $this->actingAs($ownerA)->post(route('businesses.competitors.accept', [$foreign, $foreignSuggestion]))->assertNotFound();
        $this->assertSame(CompetitorStatus::Suggested, $foreignSuggestion->fresh()->status);
    }

    public function test_admin_cancel_and_retry_and_stale_recovery(): void
    {
        Queue::fake();
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $service = app(ScanService::class);
        $scan = app(TenantContext::class)->runAs($org, fn () => $service->start($business, $owner));
        app(TenantContext::class)->clear();

        $service->cancel($scan);
        $scan->refresh();
        $this->assertSame(ScanStatus::Cancelled, $scan->status);
        $this->assertSame(0, app(EntitlementService::class)->usage($org, Feature::MonthlyScans), 'Cancelled scan refunds quota.');

        $service->retry($scan);
        $this->assertSame(ScanStatus::Pending, $scan->fresh()->status);
        $this->assertNotNull($scan->fresh()->active_lock);
        Queue::assertPushed(RunScanJob::class, 2);

        $this->travel(2)->hours();
        $this->artisan('scans:recover-stale')->assertSuccessful();
        $this->assertSame(ScanStatus::Failed, $scan->fresh()->status);
        $this->assertNull($scan->fresh()->active_lock);
    }

    public function test_admin_scan_pages(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $this->actingAs($owner)->post(route('businesses.scans.store', $business));
        $scan = Scan::withoutGlobalScopes()->sole();

        $this->actingAs($owner)->get('/admin/scans')->assertForbidden();

        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($admin)->get('/admin/scans')->assertOk()->assertSee($business->name);
        $this->actingAs($admin)->get('/admin/scans/'.$scan->id)->assertOk()->assertSee('search_visibility');
        $this->actingAs($admin)->get('/admin')->assertOk();
    }

    public function test_unselected_discovery_candidates_are_pruned(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $total = $business->discoveryCandidates()->withoutGlobalScopes()->count();
        $this->assertGreaterThan(1, $total);

        $this->travel(8)->days();
        $this->artisan('discovery:prune-candidates')->assertSuccessful();

        $remaining = $business->discoveryCandidates()->withoutGlobalScopes()->get();
        $this->assertCount(1, $remaining);
        $this->assertTrue($remaining->first()->is_selected);
    }
}
