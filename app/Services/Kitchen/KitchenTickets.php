<?php

declare(strict_types=1);

namespace App\Services\Kitchen;

use App\Enums\KitchenStatus;
use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;

/**
 * What the kitchen screen shows: orders of a branch with lines sent and not yet
 * served (sent, preparing, ready), oldest first. Voided and refunded orders drop
 * off; paid ones stay until their lines are served (pay-first cafés).
 */
final class KitchenTickets
{
    /** Orders whose lines the kitchen may still work on. */
    public const array ORDER_STATUSES = [OrderStatus::Open, OrderStatus::Sent, OrderStatus::Paid];

    /** @return Collection<int, Order> */
    public static function forBranch(int $branchId): Collection
    {
        $since = Date::now()->subHours(max(1, (int) config('pos.kitchen_ticket_hours')));
        $onTicket = fn ($q) => $q
            ->whereIn('kitchen_status', KitchenStatus::onTicket())
            ->where('sent_at', '>=', $since);

        return Order::query()
            ->where('branch_id', $branchId)
            ->whereIn('status', self::ORDER_STATUSES)
            ->whereHas('items', $onTicket)
            ->with([
                'diningTable',
                'items' => fn ($q) => $onTicket($q)->orderBy('line_no'),
                'items.modifiers',
            ])
            ->orderBy('sent_at')
            ->orderBy('number')
            ->get();
    }
}
