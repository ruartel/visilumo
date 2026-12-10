<?php

namespace Tests;

use App\Enums\OrganizationRole;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\User;
use App\Modules\Billing\EntitlementService;
use App\Modules\Tenancy\OrganizationService;
use App\Support\Tenancy\TenantContext;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function seedPlans(): void
    {
        $this->seed(PlanSeeder::class);
    }

    /**
     * Creates an organization owned by a new user, on the given plan.
     *
     * @return array{0: User, 1: Organization}
     */
    protected function createTenant(string $planCode = Plan::FREE, array $userAttributes = []): array
    {
        if (! Plan::query()->exists()) {
            $this->seedPlans();
        }

        $owner = User::factory()->create($userAttributes);
        $organization = app(OrganizationService::class)->create($owner, 'Org of '.$owner->name);

        if ($planCode !== Plan::FREE) {
            $organization->activeSubscription()->first()->update([
                'plan_id' => Plan::query()->where('code', $planCode)->value('id'),
            ]);
        }

        // Do not leak tenant/plan state from setup into the request under test.
        app(TenantContext::class)->clear();
        app()->forgetInstance(EntitlementService::class);

        return [$owner->fresh(), $organization->fresh()];
    }

    protected function addMember(Organization $organization, OrganizationRole $role): User
    {
        $user = User::factory()->create();
        $organization->members()->attach($user->getKey(), ['role' => $role->value]);
        $user->forceFill(['current_organization_id' => $organization->getKey()])->save();

        return $user->fresh();
    }
}
