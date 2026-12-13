<?php

namespace Tests\Feature;

use App\Enums\Feature;
use App\Models\ApiUsageLog;
use App\Models\Business;
use App\Models\BusinessScore;
use App\Models\Plan;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_initial_plans_and_prices_in_minor_units(): void
    {
        $this->seed(PlanSeeder::class);

        $this->assertSame(['free', 'report', 'pro', 'business', 'agency'], Plan::orderBy('sort_order')->pluck('code')->all());
        $this->assertSame(3900, Plan::where('code', 'report')->value('price_one_time_minor'));
        $this->assertSame(7900, Plan::where('code', 'pro')->value('price_monthly_minor'));
        $this->assertSame(14900, Plan::where('code', 'business')->value('price_monthly_minor'));
        $this->assertNull(Plan::where('code', 'agency')->value('price_monthly_minor'));
        $this->assertSame(1, Plan::where('is_default', true)->count());

        foreach (Plan::with('featureLimits')->get() as $plan) {
            $this->assertCount(count(Feature::cases()), $plan->featureLimits, "{$plan->code} defines every feature");
        }
    }

    public function test_plan_seeder_does_not_overwrite_admin_changes(): void
    {
        $this->seed(PlanSeeder::class);
        Plan::where('code', 'pro')->update(['price_monthly_minor' => 9900]);

        $this->seed(PlanSeeder::class);

        $this->assertSame(9900, Plan::where('code', 'pro')->value('price_monthly_minor'));
        $this->assertSame(5, Plan::count());
    }

    public function test_full_demo_seed_runs(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('users', ['email' => 'admin@visilumo.test', 'is_super_admin' => true]);
        $this->assertDatabaseCount('businesses', 4);
        $this->assertSame(4, Business::withoutGlobalScopes()->where('is_demo', true)->count());
        $this->assertSame(0, ApiUsageLog::where('cost_micros', '>', 0)->count(), 'Demo scans use fake drivers only.');
        $this->assertTrue(BusinessScore::withoutGlobalScopes()->where('simulated', true)->exists());
    }

    public function test_pricing_page_shows_configured_plans(): void
    {
        $this->seed(PlanSeeder::class);
        Plan::where('code', 'pro')->update(['price_monthly_minor' => 8900]);

        $this->get('/pricing')->assertOk()->assertSee('Pro')->assertSee('89')->assertSee('Agency');
    }
}
