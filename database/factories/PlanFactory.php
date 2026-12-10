<?php

namespace Database\Factories;

use App\Enums\PlanBillingType;
use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Plan> */
class PlanFactory extends Factory
{
    public function definition(): array
    {
        $code = fake()->unique()->lexify('plan_????');

        return [
            'code' => $code,
            'name' => ['he' => $code, 'en' => $code],
            'billing_type' => PlanBillingType::Recurring,
            'currency' => 'ILS',
            'price_monthly_minor' => 7900,
            'is_active' => true,
            'is_public' => true,
            'is_default' => false,
        ];
    }
}
