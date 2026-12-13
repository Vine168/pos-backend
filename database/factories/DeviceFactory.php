<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\DeviceType;
use App\Models\Branch;
use App\Models\Device;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Device>
 */
class DeviceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'branch_id' => Branch::factory(),
            'name' => 'POS '.fake()->numberBetween(1, 9),
            'type' => DeviceType::Pos,
            'paired_at' => now(),
        ];
    }

    public function unpaired(): static
    {
        return $this->state(['paired_at' => null]);
    }
}
