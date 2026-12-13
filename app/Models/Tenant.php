<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BusinessType;
use App\Enums\Currency;
use App\Enums\Module;
use App\Enums\RoundingMode;
use App\Enums\TenantStatus;
use App\Services\Money\KhrRounding;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A shop (customer of the SaaS). Not tenant-scoped itself: access is controlled
 * by panels/policies; every model that belongs to a tenant uses BelongsToTenant.
 *
 * @property list<string> $modules
 * @property BusinessType $business_type
 * @property Currency $default_currency
 * @property RoundingMode $khr_rounding_mode
 * @property TenantStatus $status
 * @property \Illuminate\Support\Carbon|null $suspended_at
 */
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'business_type', 'default_currency', 'khr_rounding_unit', 'khr_rounding_mode',
        'tax_rate_bp', 'tax_inclusive', 'service_charge_bp', 'cashier_discount_limit_bp',
        'modules', 'status', 'timezone', 'locale', 'suspended_at',
    ];

    protected $attributes = [
        'modules' => '["core"]',
    ];

    protected function casts(): array
    {
        return [
            'business_type' => BusinessType::class,
            'default_currency' => Currency::class,
            'khr_rounding_mode' => RoundingMode::class,
            'khr_rounding_unit' => 'integer',
            'tax_rate_bp' => 'integer',
            'tax_inclusive' => 'boolean',
            'service_charge_bp' => 'integer',
            'cashier_discount_limit_bp' => 'integer',
            'modules' => 'array',
            'status' => TenantStatus::class,
            'suspended_at' => 'datetime',
        ];
    }

    public function isActive(): bool
    {
        return $this->status === TenantStatus::Active;
    }

    public function hasModule(Module $module): bool
    {
        return $module === Module::Core || in_array($module->value, $this->modules, true);
    }

    public function khrRounding(): KhrRounding
    {
        return new KhrRounding($this->khr_rounding_unit, $this->khr_rounding_mode);
    }

    /** @return HasMany<Branch, $this> */
    public function branches(): HasMany
    {
        return $this->hasMany(Branch::class);
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<ExchangeRate, $this> */
    public function exchangeRates(): HasMany
    {
        return $this->hasMany(ExchangeRate::class);
    }
}
