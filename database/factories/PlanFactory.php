<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Plan;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Plan> */
class PlanFactory extends Factory
{
    public function definition(): array
    {
        return [
            'code' => 'plan-'.fake()->unique()->numberBetween(1, 99999),
            'name' => ['en' => 'Starter', 'km' => 'ចាប់ផ្តើម'],
            'price_usd_cents' => 1500,
            'interval' => 'month',
            'modules' => ['core', 'cafe'],
            'max_branches' => 1,
            'max_devices' => 2,
            'trial_days' => 0,
        ];
    }
}
