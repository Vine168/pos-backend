<?php

declare(strict_types=1);

namespace App\Actions\Stock;

use App\Enums\Module;
use App\Enums\StockItemMovementType;
use App\Enums\StockMovementType;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\RecipeLine;
use App\Models\StockItemMovement;
use App\Models\StockMovement;
use App\Services\Stock\InventoryLedger;
use App\Services\Stock\StockLedger;

/**
 * Takes the lines of a paid order out of stock: products with `track_stock`
 * (retail module), and the stock items in each product's recipe (any shop).
 * Runs inside the payment transaction, with the order locked, so it happens
 * exactly once; a second call for the same order does nothing.
 */
final readonly class DeductStockForOrder
{
    public function __construct(private StockLedger $ledger, private InventoryLedger $inventory) {}

    public function handle(Order $order): void
    {
        $order->loadMissing('branch.tenant');

        if ($order->branch->tenant->hasModule(Module::Retail)) {
            $this->products($order);
        }

        $this->recipes($order);
    }

    private function products(Order $order): void
    {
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

    /**
     * Each sold item uses its size's recipe lines, or the lines for every size
     * when the size has none of its own.
     */
    private function recipes(Order $order): void
    {
        if (StockItemMovement::query()->where('order_id', $order->id)->where('type', StockItemMovementType::Sale)->exists()) {
            return;
        }

        $items = OrderItem::query()->where('order_id', $order->id)->whereNotNull('product_id')->get(['id', 'product_id', 'variant_id', 'qty']);
        $recipes = RecipeLine::query()->with('stockItem')
            ->whereIn('product_id', $items->pluck('product_id')->unique()->all())
            ->get()
            ->groupBy('product_id');

        if ($recipes->isEmpty()) {
            return;
        }

        $uses = [];

        foreach ($items as $item) {
            $lines = $recipes->get($item->product_id) ?? collect();
            $own = $item->variant_id !== null ? $lines->where('variant_id', $item->variant_id) : collect();

            foreach ($own->isNotEmpty() ? $own : $lines->whereNull('variant_id') as $line) {
                $uses[] = ['stock' => $line->stockItem, 'qty' => $line->qty * $item->qty, 'order_item_id' => $item->id];
            }
        }

        // Same lock order everywhere so concurrent sales never deadlock.
        usort($uses, fn (array $a, array $b): int => $a['stock']->id <=> $b['stock']->id);

        foreach ($uses as $use) {
            $this->inventory->move($order->branch_id, $use['stock'], -$use['qty'], StockItemMovementType::Sale, [
                'order_id' => $order->id,
                'order_item_id' => $use['order_item_id'],
                'staff_id' => $order->staff_id,
            ]);
        }
    }
}
