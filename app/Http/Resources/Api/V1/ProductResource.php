<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Storage;

/**
 * A product as sold at the device's branch: `price_usd_cents` / `price_khr`
 * already include the branch override; `base_*` are the catalog prices.
 *
 * @mixin Product
 */
class ProductResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $branch = $this->branchSettings->first();

        return [
            'id' => $this->id,
            'category_id' => $this->category_id,
            'name' => $this->name,
            'description' => $this->description,
            'sku' => $this->sku,
            'barcode' => $this->barcode,
            'price_usd_cents' => $branch->price_usd_cents_override ?? $this->price_usd_cents,
            'price_khr' => $branch->price_khr_override ?? $this->price_khr,
            'base_price_usd_cents' => $this->price_usd_cents,
            'base_price_khr' => $this->price_khr,
            'image_url' => $this->image_path !== null ? Storage::disk('public')->url($this->image_path) : null,
            'track_stock' => $this->track_stock,
            'available' => $branch === null || $branch->available,
            'sold_out' => $branch !== null && $branch->sold_out,
            'send_to_kitchen' => $this->send_to_kitchen,
            'show_on_customer_display' => $this->show_on_customer_display,
            'active' => $this->active,
            'sort' => $this->sort,
            'variants' => $this->variants->map(fn (ProductVariant $v): array => [
                'id' => $v->id,
                'name' => $v->name,
                'price_delta_usd_cents' => $v->price_delta_usd_cents,
                'price_delta_khr' => $v->price_delta_khr,
                'sku' => $v->sku,
                'barcode' => $v->barcode,
                'sort' => $v->sort,
                'active' => $v->active,
            ])->values()->all(),
            'modifier_group_ids' => $this->modifierGroups->map(fn (ModifierGroup $g): int => $g->id)->values()->all(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
