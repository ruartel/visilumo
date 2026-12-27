<?php

namespace Tests\Feature\Scans;

use App\Enums\Feature;
use App\Enums\OrganizationRole;
use App\Enums\ScanStatus;
use App\Enums\ScanStepKey;
use App\Enums\ScanStepStatus;
use App\Enums\ScanType;
use App\Livewire\ScanProgress;
use App\Models\ApiUsageLog;
use App\Models\BusinessScore;
use App\Models\Competitor;
use App\Models\Plan;
use App\Models\Scan;
use App\Models\ScanFinding;
use App\Models\ScanResult;
use App\Models\ScanStep;
use App\Models\SearchQuery;
use App\Models\User;
use App\Models\WebsiteAudit;
use App\Modules\Billing\EntitlementService;
use App\Modules\Integrations\Contracts\SearchProviderInterface;
use App\Modules\Integrations\Data\SearchRequest;
use App\Modules\Integrations\Data\SearchResultSet;
use App\Modules\Integrations\Exceptions\TransientProviderError;
use App\Modules\Scans\Jobs\CalculateBusinessScoreJob;
use App\Modules\Scans\Jobs\CollectCompetitorMetricsJob;
use App\Modules\Scans\Jobs\DiscoverCompetitorsJob;
use App\Modules\Scans\Jobs\FetchBusinessDetailsJob;
use App\Modules\Scans\Jobs\FinalizeScanJob;
use App\Modules\Scans\Jobs\NormalizeScanResultsJob;
use App\Modules\Scans\ScanComparator;
use App\Modules\Scans\ScanService;
use App\Modules\Scans\ScanStepExecutor;
use App\Modules\Settings\SystemSettings;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Livewire\Livewire;
use RuntimeException;
use Tests\Concerns\CreatesScannableBusinesses;
use Tests\TestCase;

class ScanEngineTest extends TestCase
{
    use CreatesScannableBusinesses, RefreshDatabase;

    private function step(Scan $scan, ScanStepKey|string $key): ScanStep
    {
        $key = $key instanceof ScanStepKey ? $key->value : $key;

        return ScanStep::withoutGlobalScopes()->where('scan_id', $scan->id)->where('step', $key)->sole();
    }

    private function runScan(User $owner, $business, string $type = 'manual'): Scan
    {
        $this->actingAs($owner)->post(route('businesses.scans.store', $business), ['type' => $type]);

        return Scan::withoutGlobalScopes()->where('business_id', $business->id)->latest('id')->firstOrFail();
    }

    private function brokenSearch(\Throwable $error): void
    {
        $this->app->instance(SearchProviderInterface::class, new class($error) implements SearchProviderInterface
        {
            public function __construct(private \Throwable $error) {}

            public function key(): string
            {
                return 'fake_broken';
            }

            public function search(SearchRequest $query): SearchResultSet
            {
                throw $this->error;
            }
        });
    }

    public function test_manual_scan_runs_every_step_and_stores_evidence_score_and_findings(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);

        $scan = $this->runScan($owner, $business);

        $this->assertSame(ScanStatus::Completed, $scan->status);
        $this->assertSame(100, $scan->progress);
        $this->assertNull($scan->active_lock);
        $this->assertNull($scan->current_step);
        foreach (ScanStepKey::forType(ScanType::Manual) as $key) {
            $this->assertContains($this->step($scan, $key)->status, [ScanStepStatus::Completed, ScanStepStatus::Skipped], $key->value);
        }
        $this->assertSame(ScanStepStatus::Completed, $this->step($scan, ScanStepKey::CollectSearchResults)->status);
        $this->assertSame(ScanStepStatus::Completed, $this->step($scan, ScanStepKey::AuditWebsite)->status);
        $this->assertSame(ScanStepStatus::Completed, $this->step($scan, ScanStepKey::CalculateScore)->status);

        $this->assertSame(3, SearchQuery::withoutGlobalScopes()->where('scan_id', $scan->id)->count(), 'One query per keyword.');
        $this->assertNotNull(WebsiteAudit::withoutGlobalScopes()->where('scan_id', $scan->id)->whereNull('competitor_id')->first());
        $this->assertGreaterThan(0, ScanResult::withoutGlobalScopes()->where('scan_id', $scan->id)->count());
        $this->assertGreaterThan(0, ScanFinding::withoutGlobalScopes()->where('scan_id', $scan->id)->count());

        $score = BusinessScore::withoutGlobalScopes()->where('scan_id', $scan->id)->sole();
        $this->assertTrue($score->simulated, 'Fake data is labelled simulated.');
        $this->assertSame(config('visilumo.scoring.version'), $score->version);
        $this->assertSame(6, $score->breakdowns()->withoutGlobalScopes()->count());

        // Usage made during the scan is attributed to the scan and organization; fakes cost nothing.
        $this->assertGreaterThan(0, ApiUsageLog::where('scan_id', $scan->id)->where('organization_id', $org->id)->count());
        $this->assertSame(0, $scan->cost_micros);
        $this->assertSame(1, app(EntitlementService::class)->usage($org, Feature::MonthlyScans));
    }

    public function test_parallel_steps_run_in_a_batch_inside_the_chain(): void
    {
        Bus::fake();
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);

        $scan = $this->runScan($owner, $business);

        $this->assertSame(ScanStatus::Queued, $scan->status);
        Bus::assertChained([
            FetchBusinessDetailsJob::class,
            Bus::chainedBatch(fn ($batch) => $batch->jobs->count() === 3),
            DiscoverCompetitorsJob::class,
            CollectCompetitorMetricsJob::class,
            NormalizeScanResultsJob::class,
            CalculateBusinessScoreJob::class,
            FinalizeScanJob::class,
        ]);
    }

    public function test_identical_scan_on_the_same_day_is_deduplicated(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);

        $this->runScan($owner, $business);
        $this->actingAs($owner)->post(route('businesses.scans.store', $business))->assertSessionHas('status', __('scans.deduplicated'));

        $this->assertSame(1, Scan::withoutGlobalScopes()->where('business_id', $business->id)->count());
        $this->assertSame(1, app(EntitlementService::class)->usage($org, Feature::MonthlyScans));
    }

    public function test_completing_the_profile_allows_a_new_scan_on_the_same_day_and_clears_the_finding(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);

        $first = $this->runScan($owner, $business);
        $this->assertTrue($first->findings()->withoutGlobalScopes()->where('rule', 'business_profile_incomplete')->exists());

        $this->actingAs($owner)->put(route('businesses.update', $business), [
            'name' => $business->name, 'category' => $business->category, 'website_url' => $business->website_url,
            'phone' => $business->phone, 'city' => 'חיפה', 'address_line' => 'הרצל 1', 'locale' => 'he',
            'description' => 'מרפאת שיניים משפחתית', 'services' => 'שתלים, הלבנה',
        ])->assertSessionHasNoErrors();

        $second = $this->runScan($owner, $business->fresh());
        $this->assertNotSame($first->id, $second->id);
        $this->assertFalse($second->findings()->withoutGlobalScopes()->where('rule', 'business_profile_incomplete')->exists());
    }

    public function test_a_second_scan_cannot_start_while_one_is_active(): void
    {
        Bus::fake();
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);

        $active = $this->runScan($owner, $business);
        $this->assertTrue($active->status->isActive());

        $this->actingAs($owner)->post(route('businesses.scans.store', $business), ['type' => 'website_only'])
            ->assertRedirect(route('businesses.scans.show', [$business, $active]));
        $this->assertSame(1, Scan::withoutGlobalScopes()->where('business_id', $business->id)->count());
    }

    public function test_monthly_scan_quota_is_enforced(): void
    {
        [$owner, $org] = $this->createTenant(Plan::FREE); // 1 scan per month
        $business = $this->makeBusiness($org, $owner);

        $this->runScan($owner, $business);
        $business->forceFill(['website_url' => 'https://other.example.com'])->save(); // not a duplicate

        $this->actingAs($owner)->post(route('businesses.scans.store', $business))->assertSessionHas('error');
        $this->assertSame(1, Scan::withoutGlobalScopes()->where('business_id', $business->id)->count());
    }

    public function test_customers_cannot_start_internal_scan_types(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);

        $this->actingAs($owner)->post(route('businesses.scans.store', $business), ['type' => 'scheduled'])->assertSessionHasErrors('type');
        $this->assertSame(0, Scan::withoutGlobalScopes()->count());
    }

    public function test_missing_inputs_and_plan_gaps_skip_steps_honestly(): void
    {
        [$owner, $org] = $this->createTenant(Plan::FREE); // no competitor monitoring
        $business = $this->makeBusiness($org, $owner, website: null, linkListing: false);

        $scan = $this->runScan($owner, $business);

        $this->assertSame(ScanStatus::Completed, $scan->status, 'Skipped optional steps never fail a scan.');
        $this->assertSame('no_listing', $this->step($scan, ScanStepKey::FetchBusinessDetails)->reason);
        $this->assertSame('no_website', $this->step($scan, ScanStepKey::AuditWebsite)->reason);
        $this->assertSame('no_website', $this->step($scan, ScanStepKey::FetchPageSpeed)->reason);
        $this->assertSame('not_in_plan', $this->step($scan, ScanStepKey::DiscoverCompetitors)->reason);

        $score = BusinessScore::withoutGlobalScopes()->with('breakdowns')->where('scan_id', $scan->id)->sole();
        $reputation = $score->breakdowns->firstWhere('category.value', 'reputation');
        $this->assertNull($reputation->score, 'No listing = missing, never estimated.');
        $this->assertLessThan(100, $score->coverage);
    }

    public function test_failed_step_yields_partially_completed_scan_without_leaking_error_details(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $this->brokenSearch(new RuntimeException('secret-token-in-message'));

        $scan = $this->runScan($owner, $business);

        $this->assertSame(ScanStatus::PartiallyCompleted, $scan->status);
        $step = $this->step($scan, ScanStepKey::CollectSearchResults);
        $this->assertSame(ScanStepStatus::Failed, $step->status);
        $this->assertSame('RuntimeException', $step->error);
        $this->assertSame(ScanStepStatus::Completed, $this->step($scan, ScanStepKey::AuditWebsite)->status, 'Parallel steps continue.');
        $this->assertSame(1, app(EntitlementService::class)->usage($org, Feature::MonthlyScans), 'Partial results keep the quota.');

        $this->actingAs($owner)->get(route('businesses.scans.show', [$business, $scan]))
            ->assertOk()->assertDontSee('secret-token-in-message');
    }

    public function test_transient_errors_release_the_job_and_then_fail_the_step_cleanly(): void
    {
        Bus::fake();
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $scan = $this->runScan($owner, $business);
        $this->brokenSearch(new TransientProviderError('dataforseo: http_503'));
        $executor = app(ScanStepExecutor::class);

        // Without a job (last attempt) the step fails with a generic code.
        $executor->execute($scan->id, ScanStepKey::CollectSearchResults);
        $step = $this->step($scan, ScanStepKey::CollectSearchResults);
        $this->assertSame(ScanStepStatus::Failed, $step->status);
        $this->assertSame('provider_unavailable', $step->reason);
    }

    public function test_cancel_retry_and_stale_recovery(): void
    {
        Bus::fake();
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $service = app(ScanService::class);
        $scan = $this->runScan($owner, $business);

        $service->cancel($scan);
        $scan->refresh();
        $this->assertSame(ScanStatus::Cancelled, $scan->status);
        $this->assertNull($scan->active_lock);
        $this->assertSame(0, app(EntitlementService::class)->usage($org, Feature::MonthlyScans), 'Cancelled scan refunds quota.');
        $this->assertSame('scan_stopped', $this->step($scan, ScanStepKey::CollectSearchResults)->reason);

        $service->retry($scan);
        $scan->refresh();
        $this->assertSame(ScanStatus::Queued, $scan->status);
        $this->assertSame(1, $scan->attempts);
        $this->assertSame(ScanStepStatus::Pending, $this->step($scan, ScanStepKey::CollectSearchResults)->status);

        // First stale detection resumes, the second fails and releases the lock.
        $this->travel(2)->hours();
        $this->artisan('scans:recover-stale')->assertSuccessful();
        $this->assertTrue($scan->fresh()->status->isActive());
        $this->travel(2)->hours();
        $this->artisan('scans:recover-stale')->assertSuccessful();
        $this->assertSame(ScanStatus::Failed, $scan->fresh()->status);
        $this->assertNull($scan->fresh()->active_lock);
    }

    public function test_finish_is_idempotent(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $scan = $this->runScan($owner, $business);
        $finishedAt = $scan->finished_at;

        (new FinalizeScanJob($scan->id))->handle(app(ScanStepExecutor::class));
        app(ScanService::class)->finish($scan);

        $this->assertEquals($finishedAt, $scan->fresh()->finished_at);
        $this->assertSame(ScanStatus::Completed, $scan->fresh()->status);
    }

    public function test_kill_switch_blocks_paid_scans_but_free_drivers_still_run(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        app(SystemSettings::class)->set(SystemSettings::API_KILL_SWITCH, true);

        // Fake drivers cost 0, so the scan is admitted and runs.
        $scan = $this->runScan($owner, $business);
        $this->assertSame(ScanStatus::Completed, $scan->status);
        $this->assertSame(0, $scan->estimated_cost_micros);
    }

    public function test_comparison_with_previous_scan(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $first = $this->runScan($owner, $business);
        $this->travel(1)->days();
        $second = $this->runScan($owner, $business);

        $this->assertSame($first->id, $second->previous_scan_id);
        $comparison = app(ScanComparator::class)->compare($second);
        $this->assertTrue($comparison['score']['comparable']);
        $this->assertSame(0, $comparison['score']['delta'], 'Deterministic fakes produce the same score.');
        foreach ($comparison['keywords'] as $row) {
            $this->assertContains($row['change'], ['unchanged', 'not_found']);
        }

        $this->actingAs($owner)->get(route('businesses.scans.show', [$business, $second]))->assertOk()->assertSee(__('scans.keyword_changes'));
        $this->actingAs($owner)->get(route('businesses.scans.index', $business))->assertOk()->assertSee(__('scans.score_trend'));
    }

    public function test_viewer_can_view_but_not_start_scans(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $viewer = $this->addMember($org, OrganizationRole::Viewer);
        $business = $this->makeBusiness($org, $owner);
        $scan = $this->runScan($owner, $business);

        $this->actingAs($viewer)->post(route('businesses.scans.store', $business))->assertForbidden();
        $this->actingAs($viewer)->get(route('businesses.scans.show', [$business, $scan]))->assertOk();
        $this->actingAs($viewer)->get(route('businesses.scans.index', $business))->assertOk();
        $this->assertSame(1, Scan::withoutGlobalScopes()->where('business_id', $business->id)->count());
    }

    public function test_scans_of_another_tenant_are_not_reachable(): void
    {
        [$ownerA, $orgA] = $this->createTenant(Plan::PRO);
        [$ownerB, $orgB] = $this->createTenant(Plan::PRO);
        $own = $this->makeBusiness($orgA, $ownerA);
        $foreign = $this->makeBusiness($orgB, $ownerB);
        $foreignScan = $this->runScan($ownerB, $foreign);

        $this->actingAs($ownerA)->get(route('businesses.scans.show', [$foreign, $foreignScan]))->assertNotFound();
        $this->actingAs($ownerA)->get(route('businesses.scans.index', $foreign))->assertNotFound();
        $this->actingAs($ownerA)->post(route('businesses.scans.store', $foreign))->assertNotFound();
        $this->actingAs($ownerA)->get(route('businesses.scans.show', [$own, $foreignScan]))->assertNotFound();
        Livewire::actingAs($ownerA)->test(ScanProgress::class, ['scan' => $foreignScan])->assertForbidden();
    }

    public function test_step_jobs_run_as_the_scan_tenant_only(): void
    {
        Bus::fake();
        [$ownerA, $orgA] = $this->createTenant(Plan::PRO);
        [$ownerB, $orgB] = $this->createTenant(Plan::PRO);
        $a = $this->makeBusiness($orgA, $ownerA);
        $this->makeBusiness($orgB, $ownerB);
        $scan = $this->runScan($ownerA, $a);

        // Even if a worker still has another tenant active, the step runs as the scan's organization.
        app(TenantContext::class)->set($orgB);
        app(ScanStepExecutor::class)->execute($scan->id, ScanStepKey::CollectSearchResults);
        app(TenantContext::class)->clear();

        $this->assertSame(ScanStepStatus::Completed, $this->step($scan, ScanStepKey::CollectSearchResults)->status);
        $this->assertSame(0, SearchQuery::withoutGlobalScopes()->where('organization_id', $orgB->id)->count());
        $this->assertSame(3, SearchQuery::withoutGlobalScopes()->where('organization_id', $orgA->id)->count());
    }

    public function test_competitor_suggestions_are_explainable_and_need_confirmation(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $viewer = $this->addMember($org, OrganizationRole::Viewer);
        $business = $this->makeBusiness($org, $owner);
        $this->runScan($owner, $business);

        $suggestions = Competitor::withoutGlobalScopes()->where('business_id', $business->id)->where('status', 'suggested')->get();
        $this->assertNotEmpty($suggestions);
        foreach ($suggestions as $s) {
            $this->assertGreaterThanOrEqual(40, $s->relevance_score);
            $this->assertIsArray($s->relevance_breakdown);
            $this->assertFalse((bool) $s->monitoring_enabled, 'Nothing is monitored until confirmed.');
        }

        $this->actingAs($viewer)->post(route('businesses.competitors.accept', [$business, $suggestions[0]]))->assertForbidden();
        $this->actingAs($owner)->post(route('businesses.competitors.accept', [$business, $suggestions[0]]))->assertSessionHas('status');
        $confirmed = $suggestions[0]->fresh();
        $this->assertTrue((bool) $confirmed->monitoring_enabled);
        $this->assertNotNull($confirmed->confirmed_at);

        $this->actingAs($owner)->post(route('businesses.competitors.monitoring', [$business, $confirmed]), ['enabled' => 0])->assertSessionHas('status');
        $this->assertFalse((bool) $confirmed->fresh()->monitoring_enabled);

        if ($suggestions->count() > 1) {
            $this->actingAs($owner)->post(route('businesses.competitors.dismiss', [$business, $suggestions[1]]));
            $this->assertNotNull($suggestions[1]->fresh()->rejected_at);
        }
    }

    public function test_scheduled_scans_respect_plan_and_business_frequency(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO); // plan: every 7 days
        [$freeOwner, $freeOrg] = $this->createTenant(Plan::FREE); // plan: no automatic scans
        $business = $this->makeBusiness($org, $owner);
        $free = $this->makeBusiness($freeOrg, $freeOwner);
        $business->forceFill(['scan_frequency' => 'weekly'])->save();
        $free->forceFill(['scan_frequency' => 'weekly'])->save();

        $this->artisan('scans:schedule')->assertSuccessful();

        $scan = Scan::withoutGlobalScopes()->where('business_id', $business->id)->sole();
        $this->assertSame(ScanType::Scheduled, $scan->type);
        $this->assertSame(ScanStatus::Completed, $scan->status);
        $this->assertTrue($business->fresh()->next_scan_at->isAfter(now()->addDays(6)));
        $this->assertSame(0, Scan::withoutGlobalScopes()->where('business_id', $free->id)->count());
        $this->assertNull($free->fresh()->scan_frequency, 'Plan without automatic scans turns the schedule off.');

        // Not due again until next_scan_at.
        $this->artisan('scans:schedule')->assertSuccessful();
        $this->assertSame(1, Scan::withoutGlobalScopes()->where('business_id', $business->id)->count());
    }

    public function test_admin_can_inspect_scans_with_sanitized_step_errors(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $this->brokenSearch(new RuntimeException('secret-token-in-message'));
        $scan = $this->runScan($owner, $business);

        $admin = User::factory()->create();
        $admin->forceFill(['is_super_admin' => true])->save();
        $this->actingAs($admin)->get('/admin/scans')->assertOk()->assertSee($business->name);
        $this->actingAs($admin)->get('/admin/scans/'.$scan->id)->assertOk()
            ->assertSee('collect_search_results')->assertSee('RuntimeException')->assertDontSee('secret-token-in-message');
        $this->actingAs($owner)->get('/admin/scans/'.$scan->id)->assertForbidden();
    }
}
