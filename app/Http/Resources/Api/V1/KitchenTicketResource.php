<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemModifier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A kitchen ticket: an order with its lines still to make. No prices.
 *
 * @mixin Order
 */
class KitchenTicketResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'order_id' => $this->id,
            'number' => $this->number,
            'display_number' => $this->displayNumber(),
            'type' => $this->type->value,
            'source' => $this->source->value,
            'status' => $this->status->value,
            'table' => $this->diningTable === null ? null : ['id' => $this->diningTable->id, 'name' => $this->diningTable->name],
            'notes' => $this->notes,
            'sent_at' => $this->sent_at?->toIso8601ZuluString(),
            'items' => $this->items->map(fn (OrderItem $item): array => self::item($item))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function item(OrderItem $item): array
    {
        return [
            'id' => $item->id,
            'order_id' => $item->order_id,
            'name' => $item->name,
            'variant_name' => $item->variant_name,
            'qty' => $item->qty,
            'modifiers' => $item->relationLoaded('modifiers')
                ? $item->modifiers->map(fn (OrderItemModifier $m): array => $m->name)->values()->all()
                : [],
            'notes' => $item->notes,
            'kitchen_status' => $item->kitchen_status->value,
            'sent_at' => $item->sent_at?->toIso8601ZuluString(),
            'kitchen_updated_at' => $item->kitchen_updated_at?->toIso8601ZuluString(),
        ];
    }
}
