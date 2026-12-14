<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Data\BootstrapData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property BootstrapData $resource
 */
class BootstrapResource extends JsonResource
{
    public static $wrap = null;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $data = $this->resource;

        return [
            'server_time' => $data->serverTime->toIso8601ZuluString(),
            'since' => $data->since?->toIso8601ZuluString(),
            'full' => $data->since === null,
            'tenant' => new TenantSettingsResource($data->tenant),
            'branch' => new BranchResource($data->branch),
            'device' => new DeviceResource($data->device),
            'exchange_rate' => $data->exchangeRate === null ? null : [
                'usd_to_khr' => $data->exchangeRate->usd_to_khr,
                'effective_from' => $data->exchangeRate->effective_from->toIso8601ZuluString(),
            ],
            'categories' => CategoryResource::collection($data->categories),
            'products' => ProductResource::collection($data->products),
            'modifier_groups' => ModifierGroupResource::collection($data->modifierGroups),
            'tables' => DiningTableResource::collection($data->tables),
            /** Retail module: units in stock at this branch (may be negative). */
            'stock' => StockLevelResource::collection($data->stock),
            'staff' => StaffResource::collection($data->staff),
            'deleted' => (object) $data->deleted,
        ];
    }
}
