<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\StaffRole;
use App\Models\Staff;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * Default PIN is 1234.
 *
 * @extends Factory<Staff>
 */
class StaffFactory extends Factory
{
    private static ?string $pinHash = null;

    public function definition(): array
    {
        return [
            'branch_id' => null,
            'name' => fake()->firstName(),
            'pin_hash' => self::$pinHash ??= Hash::make('1234'),
            'role' => StaffRole::Cashier,
            'active' => true,
        ];
    }

    public function manager(): static
    {
        return $this->state(['role' => StaffRole::Manager]);
    }

    public function withPin(string $pin): static
    {
        return $this->state(['pin_hash' => Hash::make($pin)]);
    }

    public function inactive(): static
    {
        return $this->state(['active' => false]);
    }
}
