<?php

declare(strict_types=1);

namespace App\Actions\Stock;

use App\Enums\Module;
use App\Enums\StockMovementType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Services\Stock\StockLedger;

/**
 * Takes the lines of a paid order out of stock (retail module, products with
 * `track_stock`). Runs inside the payment transaction, with the order locked,
 * so it happens exactly once; a second call for the same order does nothing.
 */
final readonly class DeductStockForOrder
{
    public function __construct(private StockLedger $ledger) {}

    public function handle(Order $order): void
    {
        $order->loadMissing('branch.tenant');

        if (! $order->branch->tenant->hasModule(Module::Retail)) {
            return;
        }

        if (StockMovement::query()->where('order_id', $order->id)->where('type', StockMovementType::Sale)->exists()) {
            return;
        }

        $items = OrderItem::query()->where('order_id', $order->id)->whereNotNull('product_id')->get();
        $tracked = Product::query()->withTrashed()
            ->whereKey($items->pluck('product_id')->unique()->all())
            ->where('track_stock', true)
            ->pluck('id')
            ->all();

        // Same lock order everywhere (product, variant) so concurrent sales never deadlock.
        $items = $items
            ->filter(fn (OrderItem $item): bool => in_array($item->product_id, $tracked, true))
            ->sortBy(fn (OrderItem $item): string => sprintf('%012d-%012d', $item->product_id, $item->variant_id ?? 0));

        foreach ($items as $item) {
            $this->ledger->move($order->branch_id, (int) $item->product_id, $item->variant_id, -$item->qty, StockMovementType::Sale, [
                'order_id' => $order->id,
                'order_item_id' => $item->id,
                'staff_id' => $order->staff_id,
            ]);
        }
    }
}
