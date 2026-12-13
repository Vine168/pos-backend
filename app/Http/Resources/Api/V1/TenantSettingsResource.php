<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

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
        ];
    }
}
