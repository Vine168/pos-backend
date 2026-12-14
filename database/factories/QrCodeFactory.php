<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\QrCode;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Tenant-owned: create inside a tenant context and pass branch_id.
 *
 * @extends Factory<QrCode>
 */
class QrCodeFactory extends Factory
{
    public function definition(): array
    {
        return [
            'label' => null,
            'active' => true,
        ];
    }
}
