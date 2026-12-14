<?php

declare(strict_types=1);

namespace App\Actions\Kitchen;

use App\Enums\ErrorCode;
use App\Enums\KitchenStatus;
use App\Events\KitchenUpdated;
use App\Exceptions\ApiException;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Kitchen\KitchenTickets;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Moves order lines along the kitchen: sent → preparing → ready → served (any
 * of these to any other, so a mis-tap can be undone). Lines must be with the
 * kitchen of the device's branch. Prices and totals are never touched, and the
 * order version does not change (the POS keeps editing without conflicts).
 */
final readonly class UpdateKitchenStatus
{
    /**
     * @param  list<string>  $itemIds
     * @return Collection<int, OrderItem> the lines, updated
     */
    public function handle(Device $device, array $itemIds, KitchenStatus $status): Collection
    {
        return DB::transaction(function () use ($device, $itemIds, $status): Collection {
            // Lock the orders first (same lock SaveOrder takes), in a stable order.
            $orderIds = OrderItem::query()->whereIn('id', $itemIds)->distinct()->orderBy('order_id')->pluck('order_id')->all();
            $orders = Order::query()->whereKey($orderIds)->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            /** @var Collection<int, OrderItem> $items */
            $items = OrderItem::query()->whereIn('id', $itemIds)->get();

            $usable = $items->filter(function (OrderItem $item) use ($orders, $device): bool {
                $order = $orders->get($item->order_id);

                return $order instanceof Order
                    && $order->branch_id === $device->branch_id
                    && in_array($order->status, KitchenTickets::ORDER_STATUSES, true)
                    && $item->isWithKitchen();
            });

            if ($usable->count() !== count($itemIds)) {
                throw new ApiException(ErrorCode::KitchenItemUnavailable, errors: [
                    'item_ids' => [__('errors.kitchen_item_unavailable')],
                ]);
            }

            $changed = $usable->filter(fn (OrderItem $item): bool => $item->kitchen_status !== $status);

            if ($changed->isNotEmpty()) {
                $now = Date::now();
                OrderItem::query()->whereKey($changed->modelKeys())->update([
                    'kitchen_status' => $status->value,
                    'kitchen_updated_at' => $now,
                ]);

                foreach ($changed as $item) {
                    $item->kitchen_status = $status;
                    $item->kitchen_updated_at = $now;
                }

                foreach ($changed->groupBy('order_id') as $orderId => $lines) {
                    /** @var Order $order */
                    $order = $orders->get($orderId);
                    event(KitchenUpdated::for($order, $lines->all()));
                }
            }

            return $usable->values();
        });
    }
}
