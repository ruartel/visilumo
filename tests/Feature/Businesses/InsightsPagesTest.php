<?php

namespace Tests\Feature\Businesses;

use App\Enums\FindingStatus;
use App\Enums\OrganizationRole;
use App\Livewire\KeywordManager;
use App\Models\BusinessKeyword;
use App\Models\Competitor;
use App\Models\Plan;
use App\Models\Scan;
use App\Models\ScanFinding;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesScannableBusinesses;
use Tests\TestCase;

class InsightsPagesTest extends TestCase
{
    use CreatesScannableBusinesses, RefreshDatabase;

    private function scanned(string $plan = Plan::PRO): array
    {
        [$owner, $org] = $this->createTenant($plan);
        $business = $this->makeBusiness($org, $owner);
        $this->actingAs($owner)->post(route('businesses.scans.store', $business));

        return [$owner, $org, $business, Scan::withoutGlobalScopes()->where('business_id', $business->id)->sole()];
    }

    public function test_dashboard_pages_render_in_hebrew_and_english(): void
    {
        [$owner, , $business] = $this->scanned();

        foreach (['he', 'en'] as $locale) {
            $owner->forceFill(['locale' => $locale])->save();
            app()->setLocale($locale);
            $this->actingAs($owner)->get(route('businesses.show', $business))->assertOk()->assertSee(__('scoring.title'));
            $this->actingAs($owner)->get(route('businesses.search', $business))->assertOk()->assertSee(__('search.separate_note'));
            $this->actingAs($owner)->get(route('businesses.website', $business))->assertOk();
            $this->actingAs($owner)->get(route('businesses.competitors.index', $business))->assertOk()->assertSee(__('competitors.suggested'));
            $this->actingAs($owner)->get(route('businesses.scans.index', $business))->assertOk();
        }
    }

    public function test_simulated_data_is_labelled(): void
    {
        [$owner, , $business] = $this->scanned();

        $this->actingAs($owner)->get(route('businesses.show', $business))->assertOk()->assertSee(__('businesses.demo_data'));
    }

    public function test_owner_can_dismiss_and_resolve_findings(): void
    {
        [$owner, , $business, $scan] = $this->scanned();
        $finding = ScanFinding::withoutGlobalScopes()->where('scan_id', $scan->id)->firstOrFail();

        $this->actingAs($owner)->put(route('businesses.findings.update', [$business, $finding]), ['status' => 'dismissed'])->assertSessionHas('status');
        $this->assertSame(FindingStatus::Dismissed, $finding->fresh()->status);

        $this->actingAs($owner)->put(route('businesses.findings.update', [$business, $finding]), ['status' => 'bogus'])->assertSessionHasErrors('status');
    }

    public function test_viewer_can_read_but_not_change(): void
    {
        [$owner, $org, $business, $scan] = $this->scanned();
        $viewer = $this->addMember($org, OrganizationRole::Viewer);
        $finding = ScanFinding::withoutGlobalScopes()->where('scan_id', $scan->id)->firstOrFail();
        $competitor = Competitor::withoutGlobalScopes()->where('business_id', $business->id)->firstOrFail();

        $this->actingAs($viewer)->get(route('businesses.search', $business))->assertOk();
        $this->actingAs($viewer)->get(route('businesses.competitors.index', $business))->assertOk();
        $this->actingAs($viewer)->put(route('businesses.findings.update', [$business, $finding]), ['status' => 'dismissed'])->assertForbidden();
        $this->actingAs($viewer)->post(route('businesses.competitors.monitoring', [$business, $competitor]), ['enabled' => 1])->assertForbidden();
        $this->assertSame(FindingStatus::Open, $finding->fresh()->status);

        Livewire::actingAs($viewer)->test(KeywordManager::class, ['business' => $business])
            ->set('keyword', 'שתלים חיפה')->call('add')->assertForbidden();
    }

    public function test_other_tenants_cannot_reach_pages_findings_or_competitors(): void
    {
        [$ownerA, , $own] = $this->scanned();
        [, , $foreign, $foreignScan] = $this->scanned();
        $foreignFinding = ScanFinding::withoutGlobalScopes()->where('scan_id', $foreignScan->id)->firstOrFail();
        $foreignCompetitor = Competitor::withoutGlobalScopes()->where('business_id', $foreign->id)->firstOrFail();

        foreach (['businesses.search', 'businesses.website', 'businesses.competitors.index'] as $route) {
            $this->actingAs($ownerA)->get(route($route, $foreign))->assertNotFound();
        }
        $this->actingAs($ownerA)->put(route('businesses.findings.update', [$foreign, $foreignFinding]), ['status' => 'dismissed'])->assertNotFound();
        $this->actingAs($ownerA)->put(route('businesses.findings.update', [$own, $foreignFinding]), ['status' => 'dismissed'])->assertNotFound();
        $this->actingAs($ownerA)->post(route('businesses.competitors.monitoring', [$own, $foreignCompetitor]), ['enabled' => 0])->assertNotFound();
        $this->assertSame(FindingStatus::Open, $foreignFinding->fresh()->status);
    }

    public function test_keywords_carry_intent_device_priority_and_can_be_paused(): void
    {
        [$owner, , $business] = $this->scanned();

        Livewire::actingAs($owner)->test(KeywordManager::class, ['business' => $business])
            ->set('keyword', 'שתלים בחיפה')->set('intent', 'service')->set('device', 'desktop')->set('priority', 1)
            ->call('add')->assertHasNoErrors();

        $keyword = BusinessKeyword::withoutGlobalScopes()->where('business_id', $business->id)->where('keyword', 'שתלים בחיפה')->sole();
        $this->assertSame('service', $keyword->intent->value);
        $this->assertSame('desktop', $keyword->device);
        $this->assertSame(1, $keyword->priority);

        Livewire::actingAs($owner)->test(KeywordManager::class, ['business' => $business])->call('toggle', $keyword->id);
        $this->assertFalse($keyword->fresh()->is_active);

        Livewire::actingAs($owner)->test(KeywordManager::class, ['business' => $business])
            ->set('keyword', 'x y')->set('device', 'tablet')->call('add')->assertHasErrors('device');
    }

    public function test_automatic_scan_frequency_is_limited_by_plan(): void
    {
        [$owner, , $business] = $this->scanned(Plan::FREE);
        $payload = ['name' => $business->name, 'locale' => 'he', 'city' => 'חיפה', 'scan_frequency' => 'weekly'];

        $this->actingAs($owner)->put(route('businesses.update', $business), $payload)->assertSessionHasErrors('scan_frequency');

        [$proOwner, , $pro] = $this->scanned(Plan::PRO);
        $this->actingAs($proOwner)->put(route('businesses.update', $pro), ['name' => $pro->name] + $payload)->assertSessionHasNoErrors();
        $this->assertSame('weekly', $pro->fresh()->scan_frequency);
    }
}
