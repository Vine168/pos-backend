<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\BusinessType;
use App\Enums\Currency;
use App\Enums\Module;
use App\Enums\RoundingMode;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->unique()->company();

        return [
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::lower(Str::random(4)),
            'business_type' => BusinessType::Cafe,
            'default_currency' => Currency::Usd,
            'khr_rounding_unit' => 100,
            'khr_rounding_mode' => RoundingMode::HalfUp,
            'tax_rate_bp' => 0,
            'tax_inclusive' => true,
            'service_charge_bp' => 0,
            'cashier_discount_limit_bp' => 1000,
            'modules' => [Module::Core->value, Module::Cafe->value],
            'status' => TenantStatus::Active,
            'onboarded_at' => now(),
            'timezone' => 'Asia/Phnom_Penh',
            'locale' => 'km',
        ];
    }

    public function suspended(): static
    {
        return $this->state(['status' => TenantStatus::Suspended, 'suspended_at' => now()]);
    }
}
