<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\StockLevel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Units in stock of a product (variant) at the device's branch.
 *
 * @mixin StockLevel
 */
class StockLevelResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'product_id' => $this->product_id,
            'variant_id' => $this->variant_id,
            'qty' => $this->qty,
            'low_stock_threshold' => $this->low_stock_threshold,
            'low' => $this->isLow(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
