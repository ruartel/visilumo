<?php

namespace Tests\Feature\Billing;

use App\Enums\Feature;
use App\Enums\SubscriptionStatus;
use App\Models\OrganizationFeatureOverride;
use App\Models\Plan;
use App\Modules\Billing\EntitlementService;
use App\Modules\Billing\Exceptions\FeatureLimitExceeded;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class EntitlementServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): EntitlementService
    {
        return new EntitlementService;
    }

    public function test_limits_come_from_the_active_plan(): void
    {
        [, $org] = $this->createTenant(Plan::PRO);

        $this->assertSame(Plan::PRO, $this->service()->planFor($org)->code);
        $this->assertSame(1, $this->service()->limit($org, Feature::MaxBusinesses));
        $this->assertSame(30, $this->service()->limit($org, Feature::MonthlyScans));
        $this->assertTrue($this->service()->enabled($org, Feature::CompetitorMonitoring));
    }

    public function test_missing_feature_row_means_disabled_and_null_means_unlimited(): void
    {
        [, $org] = $this->createTenant(Plan::PRO);
        $plan = Plan::where('code', Plan::PRO)->first();
        $plan->featureLimits()->where('feature', Feature::ScheduledAudits->value)->delete();
        $plan->featureLimits()->where('feature', Feature::MonthlyScans->value)->update(['limit_value' => null]);

        $this->assertSame(0, $this->service()->limit($org, Feature::ScheduledAudits));
        $this->assertFalse($this->service()->enabled($org, Feature::ScheduledAudits));
        $this->assertNull($this->service()->limit($org, Feature::MonthlyScans));
        $this->assertTrue($this->service()->allowsAnother($org, Feature::MonthlyScans, 1_000_000));
    }

    public function test_falls_back_to_default_plan_without_active_subscription(): void
    {
        [, $org] = $this->createTenant(Plan::BUSINESS);
        $org->subscriptions()->update(['status' => SubscriptionStatus::Canceled]);

        $this->assertSame(Plan::FREE, $this->service()->planFor($org)->code);
    }

    public function test_organization_override_takes_precedence_until_it_expires(): void
    {
        [, $org] = $this->createTenant(Plan::AGENCY);
        OrganizationFeatureOverride::create(['organization_id' => $org->id, 'feature' => Feature::MaxBusinesses->value, 'limit_value' => 60]);
        $this->assertSame(60, $this->service()->limit($org, Feature::MaxBusinesses));

        OrganizationFeatureOverride::query()->update(['expires_at' => now()->subMinute()]);
        $this->assertSame(25, $this->service()->limit($org, Feature::MaxBusinesses));
    }

    public function test_consume_increments_monthly_usage_and_blocks_over_limit(): void
    {
        [, $org] = $this->createTenant(Plan::FREE); // 1 scan / month
        $service = $this->service();

        $this->assertSame(1, $service->consume($org, Feature::MonthlyScans));
        $this->assertSame(0, $service->remaining($org, Feature::MonthlyScans));

        try {
            $service->consume($org, Feature::MonthlyScans);
            $this->fail('Expected FeatureLimitExceeded');
        } catch (FeatureLimitExceeded $e) {
            $this->assertSame(Feature::MonthlyScans, $e->feature);
        }

        $service->release($org, Feature::MonthlyScans);
        $this->assertSame(1, $service->remaining($org, Feature::MonthlyScans));
    }

    public function test_usage_resets_each_month(): void
    {
        [, $org] = $this->createTenant(Plan::FREE);
        $this->travelTo(now()->startOfMonth()->addDays(3));
        $this->service()->consume($org, Feature::MonthlyScans);

        $this->travelTo(now()->addMonthNoOverflow()->startOfMonth()->addDay());
        $this->assertSame(1, $this->service()->remaining($org, Feature::MonthlyScans));
    }

    public function test_plan_changes_from_admin_apply_to_entitlements(): void
    {
        [, $org] = $this->createTenant(Plan::PRO);
        Plan::where('code', Plan::PRO)->first()->featureLimits()
            ->where('feature', Feature::MaxBusinesses->value)->update(['limit_value' => 2]);

        $this->assertSame(2, $this->service()->limit($org, Feature::MaxBusinesses));
    }
}
