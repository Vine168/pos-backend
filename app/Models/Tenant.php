<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BusinessType;
use App\Enums\Currency;
use App\Enums\Module;
use App\Enums\RoundingMode;
use App\Enums\SuspensionReason;
use App\Enums\TenantStatus;
use App\Services\Money\KhrRounding;
use Database\Factories\TenantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * A shop (customer of the SaaS). Not tenant-scoped itself: access is controlled
 * by panels/policies; every model that belongs to a tenant uses BelongsToTenant.
 *
 * @property list<string> $modules
 * @property list<string> $addon_modules modules bought on top of the plan (ModuleAddons)
 * @property BusinessType $business_type
 * @property Currency $default_currency
 * @property RoundingMode $khr_rounding_mode
 * @property TenantStatus $status
 * @property \Illuminate\Support\Carbon|null $suspended_at
 * @property SuspensionReason|null $suspension_reason
 * @property array<string, string>|null $legal_name
 * @property array{method?: string, account_id?: string, merchant_name?: string, currencies?: list<string>, expiry_minutes?: int}|null $khqr
 * @property array{pay_mode?: string, accept_mode?: string}|null $qr_settings
 * @property array{done?: list<string>, skipped?: list<string>}|null $onboarding
 * @property \Illuminate\Support\Carbon|null $onboarded_at
 * @property array<string, mixed>|null $preferences
 * @property array<string, mixed>|null $receipt
 * @property array{merchant_id?: string, api_key?: string}|null $payway_credentials the shop's ABA PayWay account (encrypted)
 */
class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory;

    protected $fillable = [
        'name', 'slug', 'business_type', 'default_currency', 'khr_rounding_unit', 'khr_rounding_mode',
        'tax_rate_bp', 'tax_inclusive', 'service_charge_bp', 'cashier_discount_limit_bp',
        'modules', 'addon_modules', 'status', 'timezone', 'locale', 'suspended_at', 'suspension_reason',
        'vat_tin', 'legal_name', 'tax_address',
        'name_km', 'logo_path', 'vat_registered', 'change_khr_first', 'khqr', 'qr_settings', 'onboarding', 'onboarded_at',
        'preferences', 'receipt', 'payway_credentials',
    ];

    protected $hidden = ['payway_credentials'];

    protected $attributes = [
        'modules' => '["core"]',
        'addon_modules' => '[]',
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
            'addon_modules' => 'array',
            'status' => TenantStatus::class,
            'suspended_at' => 'datetime',
            'suspension_reason' => SuspensionReason::class,
            'legal_name' => 'array',
            'vat_registered' => 'boolean',
            'change_khr_first' => 'boolean',
            'khqr' => 'array',
            'payway_credentials' => 'encrypted:array',
            'qr_settings' => 'array',
            'onboarding' => 'array',
            'onboarded_at' => 'datetime',
            'preferences' => 'array',
            'receipt' => 'array',
        ];
    }

    /** Language defaults (BO-Settings › Language); null keeps the shop language. */
    public const array PREFERENCE_DEFAULTS = ['office_locale' => null, 'names_first' => 'km'];

    /** The receipt template (BO-Receipt). */
    public const array RECEIPT_DEFAULTS = [
        'paper_width' => 58,
        'language' => 'km_en',
        'show_logo' => true,
        'show_rate' => true,
        'show_riel' => true,
        'show_vat' => true,
        'show_modifiers' => true,
        'footer' => null,
    ];

    public function preference(string $key): mixed
    {
        return ($this->preferences ?? [])[$key] ?? self::PREFERENCE_DEFAULTS[$key] ?? null;
    }

    /** @return array<string, mixed> */
    public function receiptSettings(): array
    {
        return array_replace(self::RECEIPT_DEFAULTS, array_intersect_key($this->receipt ?? [], self::RECEIPT_DEFAULTS));
    }

    public function isActive(): bool
    {
        return $this->status === TenantStatus::Active;
    }

    public function hasModule(Module $module): bool
    {
        return $module === Module::Core || in_array($module->value, $this->modules, true);
    }

    public function suspend(SuspensionReason $reason): void
    {
        $this->update(['status' => TenantStatus::Suspended, 'suspended_at' => now(), 'suspension_reason' => $reason]);
    }

    public function reactivate(): void
    {
        $this->update(['status' => TenantStatus::Active, 'suspended_at' => null, 'suspension_reason' => null]);
    }

    /** Suspended for an unpaid invoice: the owner may still open the subscription page to pay. */
    public function isSuspendedForBilling(): bool
    {
        return $this->status === TenantStatus::Suspended && $this->suspension_reason === SuspensionReason::Billing;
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

    /** @return HasMany<TelegramSetting, $this> */
    public function telegramSettings(): HasMany
    {
        return $this->hasMany(TelegramSetting::class);
    }

    /** @return HasMany<Device, $this> */
    public function devices(): HasMany
    {
        return $this->hasMany(Device::class);
    }

    /** @return HasMany<User, $this> */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasOne<Subscription, $this> */
    public function subscription(): HasOne
    {
        return $this->hasOne(Subscription::class);
    }

    /** @return HasMany<ExchangeRate, $this> */
    public function exchangeRates(): HasMany
    {
        return $this->hasMany(ExchangeRate::class);
    }
}
