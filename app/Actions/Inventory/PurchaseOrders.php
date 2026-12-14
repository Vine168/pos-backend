<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Enums\PurchaseOrderStatus;
use App\Enums\StockItemMovementType;
use App\Models\PurchaseOrder;
use App\Models\StockItem;
use App\Models\StockItemLevel;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Stock\InventoryLedger;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Purchase orders (BO-PO): draft → sent → received into stock, or cancelled.
 * Receiving sets each item's last purchase cost, which stock value, recipe
 * cost and margin use.
 */
final readonly class PurchaseOrders
{
    public function __construct(private InventoryLedger $ledger) {}

    /**
     * @param  list<array{stock_item_id: int, qty: int, unit_cost_usd_cents: int}>  $lines  qty in base units
     */
    public function create(int $branchId, int $supplierId, array $lines, ?User $user, ?string $expectedOn = null, ?string $note = null): PurchaseOrder
    {
        $lines = array_values(array_filter($lines, fn (array $l): bool => $l['qty'] > 0));

        if ($lines === []) {
            throw new InvalidArgumentException('A purchase order needs at least one item.');
        }

        return DB::transaction(function () use ($branchId, $supplierId, $lines, $user, $expectedOn, $note): PurchaseOrder {
            $items = StockItem::query()->whereKey(array_column($lines, 'stock_item_id'))->get()->keyBy('id');
            // Numbers are per shop: lock the shop's row so two new orders wait for each other
            // (the unique index is the backstop).
            Tenant::query()->whereKey(app(TenantContext::class)->idOrFail())->lockForUpdate()->value('id');
            $next = (int) PurchaseOrder::query()->max('number') + 1;

            $order = new PurchaseOrder(['branch_id' => $branchId, 'supplier_id' => $supplierId, 'expected_on' => $expectedOn, 'note' => $note]);
            $order->number = $next;
            $order->status = PurchaseOrderStatus::Draft;
            $order->created_by = $user?->id;
            $order->save();

            $total = 0;

            foreach ($lines as $i => $line) {
                $item = $items->get($line['stock_item_id']) ?? throw new InvalidArgumentException('Unknown stock item.');
                $lineTotal = $item->unit->cost($line['qty'], $line['unit_cost_usd_cents']);
                $total += $lineTotal;
                $order->lines()->create([
                    'stock_item_id' => $item->id,
                    'qty' => $line['qty'],
                    'unit_cost_usd_cents' => $line['unit_cost_usd_cents'],
                    'line_total_usd_cents' => $lineTotal,
                    'sort' => $i,
                ]);
            }

            $order->total_usd_cents = $total;
            $order->save();

            return $order;
        });
    }

    /**
     * Low items at the branch from this supplier, topped up to twice their
     * reorder point (BO-PO "Suggested from low stock").
     *
     * @return list<array{stock_item_id: int, qty: int, unit_cost_usd_cents: int}>
     */
    public function suggest(int $branchId, int $supplierId): array
    {
        return StockItem::query()
            ->where('supplier_id', $supplierId)
            ->where('active', true)
            ->with(['levels' => fn ($q) => $q->where('branch_id', $branchId)])
            ->orderBy('sort')
            ->get()
            ->map(function (StockItem $item): ?array {
                $level = $item->levels->first();
                $onHand = $level instanceof StockItemLevel ? $level->qty : 0;
                $reorder = $level->reorder_point ?? $item->reorder_point;

                if ($reorder === null || $onHand > $reorder) {
                    return null;
                }

                // Round up to whole display units (L, kg, pcs) as suppliers sell them.
                $factor = $item->unit->factor();
                $qty = (int) (ceil(max(1, 2 * $reorder - $onHand) / $factor) * $factor);

                return ['stock_item_id' => $item->id, 'qty' => $qty, 'unit_cost_usd_cents' => $item->unit_cost_usd_cents ?? 0];
            })
            ->filter()
            ->values()
            ->all();
    }

    public function markSent(PurchaseOrder $order): void
    {
        if ($order->status !== PurchaseOrderStatus::Draft) {
            throw new InvalidArgumentException('Only a draft can be sent.');
        }

        $order->status = PurchaseOrderStatus::Sent;
        $order->sent_at = Date::now();
        $order->save();
    }

    /**
     * Puts what arrived into stock. Lines not listed arrive as ordered.
     *
     * @param  array<int, array{received_qty: int, unit_cost_usd_cents?: int|null}>  $received  by line id; qty in base units
     */
    public function receive(PurchaseOrder $order, array $received, ?User $user): void
    {
        DB::transaction(function () use ($order, $received, $user): void {
            $order = PurchaseOrder::query()->whereKey($order->id)->lockForUpdate()->firstOrFail();

            if (! in_array($order->status, [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Sent], true)) {
                throw new InvalidArgumentException('This purchase order is already closed.');
            }

            $total = 0;

            foreach ($order->lines()->with('stockItem')->get()->sortBy('stock_item_id') as $line) {
                $qty = max(0, (int) ($received[$line->id]['received_qty'] ?? $line->qty));
                $cost = $received[$line->id]['unit_cost_usd_cents'] ?? $line->unit_cost_usd_cents;
                $item = $line->stockItem;

                if ($cost !== $item->unit_cost_usd_cents) {
                    $item->update(['unit_cost_usd_cents' => $cost]);
                }

                if ($qty > 0) {
                    $this->ledger->move($order->branch_id, $item, $qty, StockItemMovementType::Received, [
                        'purchase_order_id' => $order->id,
                        'user_id' => $user?->id,
                    ]);
                }

                $lineTotal = $item->unit->cost($qty, $cost);
                $total += $lineTotal;
                $line->update(['received_qty' => $qty, 'unit_cost_usd_cents' => $cost, 'line_total_usd_cents' => $lineTotal]);
            }

            $order->status = PurchaseOrderStatus::Received;
            $order->received_at = Date::now();
            $order->received_by = $user?->id;
            $order->total_usd_cents = $total;
            $order->save();
        });
    }

    public function cancel(PurchaseOrder $order): void
    {
        if (! in_array($order->status, [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Sent], true)) {
            throw new InvalidArgumentException('This purchase order is already closed.');
        }

        $order->status = PurchaseOrderStatus::Cancelled;
        $order->cancelled_at = Date::now();
        $order->save();
    }
}
