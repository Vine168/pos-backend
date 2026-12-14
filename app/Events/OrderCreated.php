<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Order;

final class OrderCreated extends BranchBroadcast
{
    public static function for(Order $order): self
    {
        return new self($order->tenant_id, $order->branch_id, ['order' => self::orderSummary($order)]);
    }

    public function broadcastAs(): string
    {
        return 'order.created';
    }
}
