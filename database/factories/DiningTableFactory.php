<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\DiningTable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Tenant-owned: create inside a tenant context and pass branch_id.
 *
 * @extends Factory<DiningTable>
 */
class DiningTableFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => 'T'.fake()->unique()->numberBetween(1, 999),
            'floor' => null,
            'seats' => 4,
            'sort' => 0,
            'active' => true,
        ];
    }
}
