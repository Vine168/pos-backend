<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * @mixin Tenant
 */
class TenantSettingsResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'business_type' => $this->business_type->value,
            'default_currency' => $this->default_currency->value,
            'locale' => $this->locale,
            'timezone' => $this->timezone,
            'modules' => $this->modules,
            'khr_rounding' => ['unit' => $this->khr_rounding_unit, 'mode' => $this->khr_rounding_mode->value],
            'tax_rate_bp' => $this->tax_rate_bp,
            'tax_inclusive' => $this->tax_inclusive,
            'service_charge_bp' => $this->service_charge_bp,
            'cashier_discount_limit_bp' => $this->cashier_discount_limit_bp,
            'name_km' => $this->name_km,
            'logo_url' => $this->logo_path !== null ? Storage::disk('public')->url($this->logo_path) : null,
            /** Which product name shows first: km or en. */
            'names_first' => $this->preference('names_first'),
            'vat_registered' => (bool) $this->vat_registered,
            /** BO-Receipt: paper_width 58|80, language km_en|km|en, show_* switches, footer (the branch footer wins). */
            'receipt' => $this->receiptSettings(),
        ];
    }
}
