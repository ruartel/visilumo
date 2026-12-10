<?php

namespace Database\Factories;

use App\Enums\BusinessStatus;
use App\Models\Business;
use App\Models\Organization;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Business> */
class BusinessFactory extends Factory
{
    public function definition(): array
    {
        return [
            'organization_id' => Organization::factory(),
            'name' => fake()->company(),
            'category' => fake()->randomElement(['Dental clinic', 'Restaurant', 'Law firm', 'Hair salon', 'Plumber']),
            // RFC 2606 reserved domain: never points to a real business.
            'website_url' => 'https://'.fake()->unique()->slug(2).'.example.com',
            'locale' => 'he',
            'status' => BusinessStatus::Active,
        ];
    }
}
