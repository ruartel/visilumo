<?php

namespace Tests\Feature\Ai;

use App\Enums\OrganizationRole;
use App\Enums\RecommendationStatus;
use App\Enums\TaskStatus;
use App\Models\AdvisorConversation;
use App\Models\AiExecution;
use App\Models\Business;
use App\Models\GeneratedContent;
use App\Models\GeoQuery;
use App\Models\GeoRun;
use App\Models\IntelligenceReport;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Recommendation;
use App\Models\Task;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesScannableBusinesses;
use Tests\TestCase;

/**
 * Customer AI pages: every page renders for members, viewers can read but not act, and nothing from
 * another organization is reachable.
 */
class AiDashboardTest extends TestCase
{
    use CreatesScannableBusinesses, RefreshDatabase;

    /** @return array{0: User, 1: Organization, 2: Business} */
    private function scannedBusiness(string $plan = Plan::PRO): array
    {
        [$owner, $org] = $this->createTenant($plan);
        $business = $this->makeBusiness($org, $owner);
        $this->actingAs($owner)->post(route('businesses.scans.store', $business));

        return [$owner, $org, $business];
    }

    public function test_every_ai_page_renders_after_a_full_flow(): void
    {
        [$owner, , $business] = $this->scannedBusiness();

        $this->actingAs($owner)->post(route('businesses.ai.store', $business))->assertRedirect();
        $this->actingAs($owner)->post(route('businesses.geo.suggest', $business))->assertRedirect();
        $this->actingAs($owner)->post(route('businesses.geo.runs.store', $business))->assertRedirect();
        $this->actingAs($owner)->post(route('businesses.content.store', $business), ['content_type' => 'meta_description', 'locale' => 'he'])->assertRedirect();
        $this->actingAs($owner)->post(route('businesses.advisor.store', $business), ['question' => 'מה לתקן קודם?'])->assertRedirect();

        $run = GeoRun::withoutGlobalScopes()->where('business_id', $business->id)->firstOrFail();
        $conversation = AdvisorConversation::withoutGlobalScopes()->where('business_id', $business->id)->firstOrFail();

        foreach ([
            route('businesses.ai.show', $business),
            route('businesses.geo.index', $business),
            route('businesses.geo.runs.show', [$business, $run]),
            route('businesses.recommendations.index', $business),
            route('businesses.plan.index', $business),
            route('businesses.content.index', $business),
            route('businesses.advisor.index', [$business, 'conversation' => $conversation->id]),
            route('businesses.goals.edit', $business),
        ] as $url) {
            $this->actingAs($owner)->get($url)->assertOk()->assertDontSee('ai.', false);
        }

        $report = IntelligenceReport::withoutGlobalScopes()->where('business_id', $business->id)->firstOrFail();
        $this->assertContains($report->status, ['completed', 'partial']);
        $this->actingAs($owner)->get(route('businesses.ai.show', $business))->assertSee(__('ai.simulated_notice'));
    }

    public function test_viewing_ai_pages_never_triggers_ai_work(): void
    {
        [$owner, , $business] = $this->scannedBusiness();
        $before = AiExecution::query()->count();

        foreach (['businesses.ai.show', 'businesses.geo.index', 'businesses.recommendations.index', 'businesses.plan.index', 'businesses.content.index', 'businesses.advisor.index'] as $route) {
            $this->actingAs($owner)->get(route($route, $business))->assertOk();
        }

        $this->assertSame($before, AiExecution::query()->count());
        $this->assertSame(0, IntelligenceReport::withoutGlobalScopes()->count());
    }

    public function test_viewer_can_read_but_not_start_or_change_anything(): void
    {
        [$owner, $org, $business] = $this->scannedBusiness();
        $viewer = $this->addMember($org, OrganizationRole::Viewer);
        $this->actingAs($owner)->post(route('businesses.geo.suggest', $business));
        $query = GeoQuery::withoutGlobalScopes()->where('business_id', $business->id)->firstOrFail();
        $rec = Recommendation::withoutGlobalScopes()->where('business_id', $business->id)->firstOrFail();

        $this->actingAs($viewer)->get(route('businesses.ai.show', $business))->assertOk()->assertDontSee(__('ai.overview.generate'));
        $this->actingAs($viewer)->get(route('businesses.recommendations.index', $business))->assertOk();

        $this->actingAs($viewer)->post(route('businesses.ai.store', $business))->assertForbidden();
        $this->actingAs($viewer)->post(route('businesses.geo.runs.store', $business))->assertForbidden();
        $this->actingAs($viewer)->post(route('businesses.geo.suggest', $business))->assertForbidden();
        $this->actingAs($viewer)->post(route('businesses.geo.queries.store', $business), ['query_text' => 'שאלה כלשהי לבדיקה', 'query_type' => 'local_recommendation', 'locale' => 'he'])->assertForbidden();
        $this->actingAs($viewer)->post(route('businesses.geo.queries.toggle', [$business, $query]), ['active' => 0])->assertForbidden();
        $this->actingAs($viewer)->put(route('businesses.recommendations.update', [$business, $rec]), ['status' => 'dismissed'])->assertForbidden();
        $this->actingAs($viewer)->post(route('businesses.plan.store', $business))->assertForbidden();
        $this->actingAs($viewer)->post(route('businesses.content.store', $business), ['content_type' => 'faq', 'locale' => 'he'])->assertForbidden();
        $this->actingAs($viewer)->post(route('businesses.advisor.store', $business), ['question' => 'hello there'])->assertForbidden();
        $this->actingAs($viewer)->put(route('businesses.goals.update', $business), ['goals' => ['reputation' => 1]])->assertForbidden();

        $this->assertSame(0, IntelligenceReport::withoutGlobalScopes()->count());
        $this->assertSame(RecommendationStatus::New, $rec->fresh()->status);
    }

    public function test_another_organization_cannot_see_or_touch_ai_data(): void
    {
        [$owner, , $business] = $this->scannedBusiness();
        $this->actingAs($owner)->post(route('businesses.ai.store', $business));
        $this->actingAs($owner)->post(route('businesses.geo.suggest', $business));
        $this->actingAs($owner)->post(route('businesses.geo.runs.store', $business));
        $this->actingAs($owner)->post(route('businesses.content.store', $business), ['content_type' => 'faq', 'locale' => 'he']);
        $this->actingAs($owner)->post(route('businesses.plan.store', $business));

        [$intruder, $otherOrg] = $this->createTenant(Plan::PRO);
        $otherBusiness = $this->makeBusiness($otherOrg, $intruder);
        $query = GeoQuery::withoutGlobalScopes()->where('business_id', $business->id)->firstOrFail();
        $run = GeoRun::withoutGlobalScopes()->where('business_id', $business->id)->firstOrFail();
        $rec = Recommendation::withoutGlobalScopes()->where('business_id', $business->id)->firstOrFail();
        $task = Task::withoutGlobalScopes()->where('business_id', $business->id)->firstOrFail();
        $content = GeneratedContent::withoutGlobalScopes()->where('business_id', $business->id)->firstOrFail();

        // Their business pages.
        foreach (['businesses.ai.show', 'businesses.geo.index', 'businesses.recommendations.index', 'businesses.plan.index', 'businesses.content.index', 'businesses.advisor.index', 'businesses.goals.edit'] as $route) {
            $this->actingAs($intruder)->get(route($route, $business))->assertNotFound();
        }
        $this->actingAs($intruder)->post(route('businesses.ai.store', $business))->assertNotFound();

        // Their records through the intruder's own business.
        $this->actingAs($intruder)->get(route('businesses.geo.runs.show', [$otherBusiness, $run]))->assertNotFound();
        $this->actingAs($intruder)->put(route('businesses.geo.queries.update', [$otherBusiness, $query]), ['query_text' => 'hijack question here', 'query_type' => 'local_recommendation', 'locale' => 'he'])->assertNotFound();
        $this->actingAs($intruder)->put(route('businesses.recommendations.update', [$otherBusiness, $rec]), ['status' => 'dismissed'])->assertNotFound();
        $this->actingAs($intruder)->put(route('businesses.tasks.update', [$otherBusiness, $task]), ['status' => 'completed'])->assertNotFound();
        $this->actingAs($intruder)->delete(route('businesses.content.destroy', [$otherBusiness, $content]))->assertNotFound();
        $this->actingAs($intruder)->get(route('businesses.content.index', [$otherBusiness, 'content' => $content->id]))->assertOk()->assertDontSee($content->content);

        $this->assertSame(RecommendationStatus::New, $rec->fresh()->status);
        $this->assertSame(TaskStatus::Pending, $task->fresh()->status);
        $this->assertNotNull($content->fresh());
    }
}
