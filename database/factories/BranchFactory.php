<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Tenant-owned: create inside a tenant context (tenant_id is filled automatically).
 *
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->streetName().' Branch',
            'address' => fake()->address(),
            'phone' => '012'.fake()->numerify('######'),
            'business_day_cutoff' => '04:00:00',
            'active' => true,
        ];
    }
}
