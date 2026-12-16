<?php

namespace Tests\Feature\Integrations;

use App\Models\ApiBudget;
use App\Models\Plan;
use App\Models\ProviderRequest;
use App\Models\ProviderSetting;
use App\Modules\Integrations\Budget\ApiBudgetService;
use App\Modules\Integrations\Exceptions\ApiCallBlocked;
use App\Modules\Integrations\Exceptions\TransientProviderError;
use App\Modules\Integrations\Support\UsageContext;
use App\Modules\Scans\Exceptions\ScanBudgetUnavailable;
use App\Modules\Scans\ScanBudget;
use App\Modules\Settings\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ApiBudgetTest extends TestCase
{
    use RefreshDatabase;

    private function budgets(): ApiBudgetService
    {
        return app(ApiBudgetService::class);
    }

    public function test_reservations_are_atomic_and_never_exceed_the_limit(): void
    {
        app(SystemSettings::class)->set(SystemSettings::DAILY_API_BUDGET_MICROS, 10_000);
        $service = $this->budgets();

        $a = $service->reserve('dataforseo', 'search.query', 6_000, 'hash-a');
        try {
            $service->reserve('dataforseo', 'search.query', 6_000, 'hash-b');
            $this->fail('Second reservation would exceed the daily budget.');
        } catch (ApiCallBlocked $e) {
            $this->assertSame('budget_exceeded', $e->reason);
        }
        $this->assertSame(1, ProviderRequest::count(), 'A refused reservation leaves nothing behind.');
        $this->assertSame(6_000, (int) ApiBudget::where('scope', 'global')->where('period', 'daily')->value('reserved_micros'));

        // Releasing frees the room; settling at actual cost moves reserved to spent.
        $service->release($a, 'not_sent');
        $b = $service->reserve('dataforseo', 'search.query', 6_000, 'hash-b');
        $service->settle($b, true, 4_000);
        $daily = ApiBudget::where('scope', 'global')->where('period', 'daily')->first();
        $this->assertSame(0, (int) $daily->reserved_micros);
        $this->assertSame(4_000, (int) $daily->spent_micros);
        $this->assertSame(4_000, $b->fresh()->actual_cost_micros);
    }

    public function test_settle_is_idempotent(): void
    {
        $service = $this->budgets();
        $r = $service->reserve('dataforseo', 'search.query', 1_000, 'h');
        $service->settle($r, true, 900);
        $service->settle($r, true, 900);

        $this->assertSame(900, (int) ApiBudget::where('scope', 'global')->where('period', 'daily')->value('spent_micros'));
    }

    public function test_identical_request_in_flight_is_not_sent_twice(): void
    {
        $this->budgets()->reserve('dataforseo', 'search.query', 1_000, 'same');

        $this->expectException(TransientProviderError::class);
        $this->budgets()->reserve('dataforseo', 'search.query', 1_000, 'same');
    }

    public function test_provider_organization_and_scan_budgets_apply(): void
    {
        [, $org] = $this->createTenant(Plan::FREE); // plan budget 200_000 micros / month
        ProviderSetting::create(['provider' => 'dataforseo', 'is_enabled' => true, 'daily_budget_micros' => 5_000]);
        $service = $this->budgets();

        try {
            $service->reserve('dataforseo', 'search.query', 5_001, 'p');
            $this->fail('Provider daily budget.');
        } catch (ApiCallBlocked) {
        }

        app(UsageContext::class)->runFor($org->id, null, function () use ($service) {
            try {
                $service->reserve('google_places', 'business.get', 200_001, 'o');
                $this->fail('Organization monthly budget.');
            } catch (ApiCallBlocked) {
            }
        });

        config(['visilumo.cost_control.scan_budget_micros' => 1_000]);
        app(UsageContext::class)->runFor($org->id, 999, function () use ($service) {
            $this->expectException(ApiCallBlocked::class);
            $service->reserve('google_places', 'business.get', 1_001, 's');
        });
    }

    public function test_stale_reservations_are_reconciled_at_their_estimate(): void
    {
        $r = $this->budgets()->reserve('dataforseo', 'search.query', 3_000, 'x');
        $this->travel(2)->hours();

        $this->artisan('api:reconcile')->assertSuccessful();

        $this->assertSame(ProviderRequest::STATUS_FAILED, $r->fresh()->status);
        $this->assertSame(3_000, $r->fresh()->actual_cost_micros, 'Unknown outcome is never assumed free.');
    }

    public function test_scan_admission_uses_kill_switch_and_remaining_budget(): void
    {
        [, $org] = $this->createTenant(Plan::PRO);
        $scanBudget = app(ScanBudget::class);

        $scanBudget->assertCanStart(0, $org); // free scans always pass
        $scanBudget->assertCanStart(100_000, $org);

        app(SystemSettings::class)->set(SystemSettings::DAILY_API_BUDGET_MICROS, 50_000);
        try {
            $scanBudget->assertCanStart(50_001, $org);
            $this->fail('Over budget must be refused.');
        } catch (ScanBudgetUnavailable) {
        }

        app(SystemSettings::class)->set(SystemSettings::API_KILL_SWITCH, true);
        $this->expectException(ScanBudgetUnavailable::class);
        $scanBudget->assertCanStart(1, $org);
    }
}
