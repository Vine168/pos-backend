<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\DiningTable;
use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A restaurant table. `open_orders` is present on the floor view (GET /tables).
 *
 * @mixin DiningTable
 */
class DiningTableResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'floor' => $this->floor,
            'seats' => $this->seats,
            'sort' => $this->sort,
            'active' => $this->active,
            'open_orders' => $this->whenLoaded('openOrders', fn () => $this->openOrders->map(fn (Order $order): array => [
                'id' => $order->id,
                'number' => $order->number,
                'display_number' => $order->displayNumber(),
                'status' => $order->status->value,
                'total_usd_cents' => $order->total_usd_cents,
                'due_usd_cents' => $order->dueUsdCents(),
                'opened_at' => $order->opened_at->toIso8601ZuluString(),
            ])->values()->all()),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
