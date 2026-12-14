<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Order;
use App\Models\OrderItem;

/** Lines of an order moved along the kitchen (`kitchen.updated`). */
final class KitchenUpdated extends BranchBroadcast
{
    /**
     * @param  list<OrderItem>  $items
     */
    public static function for(Order $order, array $items): self
    {
        return new self($order->tenant_id, $order->branch_id, [
            'order' => self::orderSummary($order),
            'items' => array_map(fn (OrderItem $item): array => [
                'id' => $item->id,
                'kitchen_status' => $item->kitchen_status->value,
                'kitchen_updated_at' => $item->kitchen_updated_at?->toIso8601ZuluString(),
            ], $items),
        ]);
    }

    public function broadcastAs(): string
    {
        return 'kitchen.updated';
    }
}
