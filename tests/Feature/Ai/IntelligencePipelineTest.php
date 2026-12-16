<?php

namespace Tests\Feature\Ai;

use App\Models\Competitor;
use App\Models\IntelligenceReport;
use App\Models\Plan;
use App\Models\Recommendation;
use App\Models\Scan;
use App\Models\Task;
use App\Modules\Intelligence\IntelligenceService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesScannableBusinesses;
use Tests\TestCase;

class IntelligencePipelineTest extends TestCase
{
    use CreatesScannableBusinesses, RefreshDatabase;

    public function test_full_report_runs_every_component_with_fake_provider(): void
    {
        [$owner, $org] = $this->createTenant(Plan::PRO);
        $business = $this->makeBusiness($org, $owner);
        $this->actingAs($owner)->post(route('businesses.scans.store', $business));
        foreach (Competitor::withoutGlobalScopes()->where('business_id', $business->id)->limit(2)->get() as $competitor) {
            $this->actingAs($owner)->post(route('businesses.competitors.accept', [$business, $competitor]));
        }
        $this->travel(1)->days();
        $this->actingAs($owner)->post(route('businesses.scans.store', $business));
        $this->assertGreaterThan(0, Scan::withoutGlobalScopes()->where('business_id', $business->id)->count());

        $report = app(TenantContext::class)->runAs($org, fn () => app(IntelligenceService::class)->request($business, $owner));
        $report = IntelligenceReport::withoutGlobalScopes()->find($report->id);

        $this->assertSame('full', $report->depth);
        $this->assertContains($report->status, ['completed', 'partial'], json_encode($report->components));
        dump($report->status, $report->components);
        $this->assertNotEmpty($report->summary);
        $this->assertGreaterThan(0, Recommendation::withoutGlobalScopes()->where('business_id', $business->id)->count());
        $this->assertGreaterThan(0, Task::withoutGlobalScopes()->where('business_id', $business->id)->count());
    }
}
