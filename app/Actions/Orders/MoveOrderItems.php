<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Enums\ErrorCode;
use App\Enums\Module;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Events\OrderCreated;
use App\Events\OrderUpdated;
use App\Exceptions\ApiException;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\OrderItem;
use App\Services\Audit\AuditLogger;
use App\Services\Money\OrderCalculator;
use App\Services\Money\OrderLine;
use App\Services\Pos\ClientIds;
use App\Services\Pos\OrderNumbers;
use App\Services\Pos\PosContext;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Moves whole lines from one unpaid order to another: merging two tables, or
 * splitting a table's bill by item. Lines keep their prices and kitchen
 * progress (nothing is re-sent to the kitchen). The target is an open order of
 * the branch, or a new order (client id) on the source's table or `tableId`.
 * A source left with no lines is closed as voided ("merged into …"); nothing was
 * charged on it, so no manager is needed. Orders with a discount are refused:
 * the discount would no longer match what staff agreed.
 */
final readonly class MoveOrderItems
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  list<string>  $itemIds
     * @return array{0: Order, 1: Order} [source, target]
     */
    public function handle(PosContext $context, Order $source, array $itemIds, ?string $targetId, ?string $newOrderId, ?int $tableId, ?int $version): array
    {
        if (! $context->branch->tenant->hasModule(Module::Restaurant)) {
            throw new ApiException(ErrorCode::ModuleNotEnabled);
        }

        if ($tableId !== null) {
            $this->assertTable($context, $tableId);
        }

        if ($newOrderId !== null && Order::query()->whereKey($newOrderId)->exists()) {
            $targetId = $newOrderId;
            $newOrderId = null;
        } elseif ($newOrderId !== null) {
            ClientIds::assertFree(Order::class, $newOrderId);
        }

        return DB::transaction(function () use ($context, $source, $itemIds, $targetId, $newOrderId, $tableId, $version): array {
            /** @var list<Order> $locked */
            $locked = Order::query()
                ->whereKey(array_values(array_filter([$source->id, $targetId])))
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->all();

            $source = collect($locked)->firstWhere('id', $source->id) ?? throw new ApiException(ErrorCode::NotFound);
            $target = $targetId !== null ? collect($locked)->firstWhere('id', $targetId) : null;

            if ($targetId !== null && $target === null) {
                throw new ApiException(ErrorCode::NotFound);
            }

            if ($target !== null && $target->id === $source->id) {
                throw new ApiException(ErrorCode::ValidationFailed, errors: ['target_order_id' => [__('errors.validation_failed')]]);
            }

            foreach (array_filter([$source, $target]) as $order) {
                $context->assertBranch($order->branch_id);
            }

            // A retry after a lost response: everything already moved, nothing to do.
            if ($target !== null && OrderItem::query()->where('order_id', $target->id)->whereKey($itemIds)->count() === count(array_unique($itemIds))) {
                return [$source, $target];
            }

            foreach (array_filter([$source, $target]) as $order) {
                $this->assertMovable($order);
            }

            if ($version !== null && $source->version !== $version) {
                throw new ApiException(ErrorCode::OrderVersionConflict);
            }

            $moving = OrderItem::query()->where('order_id', $source->id)->whereKey($itemIds)->get();

            if ($moving->count() !== count(array_unique($itemIds))) {
                throw new ApiException(ErrorCode::ValidationFailed, errors: ['item_ids' => [__('errors.validation_failed')]]);
            }

            $target ??= $this->newOrder($context, $source, (string) $newOrderId, $tableId);

            $offset = (int) OrderItem::query()->where('order_id', $target->id)->max('line_no');
            foreach ($moving->sortBy('line_no')->values() as $i => $item) {
                $item->forceFill(['order_id' => $target->id, 'line_no' => $offset + $i + 1])->save();
            }

            $withKitchen = $moving->contains(fn (OrderItem $item): bool => $item->isWithKitchen());
            if ($withKitchen && $target->status === OrderStatus::Open) {
                $target->status = OrderStatus::Sent;
                $target->sent_at ??= Date::now();
            }

            $this->recalculate($target);
            $created = ! $target->exists;
            $target->version = $created ? 1 : $target->version + 1;
            $target->save();
            $this->retotalItems($target);

            $emptied = ! OrderItem::query()->where('order_id', $source->id)->exists();
            if ($emptied) {
                $source->forceFill([
                    'status' => OrderStatus::Voided,
                    'voided_at' => Date::now(),
                    'voided_by' => $context->staff->id,
                    'void_reason' => 'Merged into '.$target->displayNumber(),
                ]);
            }
            $this->recalculate($source);
            $source->version++;
            $source->save();
            $this->retotalItems($source);

            $this->audit->log('order.items_moved', $source, $context->staff, [
                'to_order_id' => $target->id,
                'to_number' => $target->number,
                'item_ids' => $moving->pluck('id')->all(),
                'usd_cents' => $moving->sum('total_usd_cents'),
                'closed' => $emptied,
            ], $context->branch->id);

            event($created ? OrderCreated::for($target) : OrderUpdated::for($target));
            event(OrderUpdated::for($source));

            return [$source, $target];
        });
    }

    private function assertMovable(Order $order): void
    {
        if (! $order->isEditable()) {
            throw new ApiException($order->paid_usd_cents > 0 ? ErrorCode::OrderHasPayments : ErrorCode::OrderNotEditable);
        }

        if ($order->discount_type !== null) {
            throw new ApiException(ErrorCode::OrderHasDiscount);
        }
    }

    private function assertTable(PosContext $context, int $tableId): void
    {
        $exists = DiningTable::query()
            ->whereKey($tableId)
            ->where('branch_id', $context->branch->id)
            ->where('active', true)
            ->exists();

        if (! $exists) {
            throw new ApiException(ErrorCode::TableNotFound, errors: ['table_id' => [__('errors.table_not_found')]]);
        }
    }

    /** A new bill with the source's rate, tax and rounding, so a split adds up to the original. */
    private function newOrder(PosContext $context, Order $source, string $id, ?int $tableId): Order
    {
        $order = new Order([
            'id' => $id,
            'branch_id' => $source->branch_id,
            'device_id' => $context->device->id,
            'staff_id' => $context->staff->id,
            'shift_id' => $context->openShift()?->id,
            'source' => OrderSource::Pos,
            'status' => OrderStatus::Open,
            'type' => $tableId !== null || $source->table_id !== null ? OrderType::DineIn : $source->type,
            'table_id' => $tableId ?? $source->table_id,
            'opened_at' => $source->opened_at,
            'exchange_rate_snapshot' => $source->exchange_rate_snapshot,
            'khr_rounding_unit' => $source->khr_rounding_unit,
            'khr_rounding_mode' => $source->khr_rounding_mode,
            'tax_rate_bp' => $source->tax_rate_bp,
            'tax_inclusive' => $source->tax_inclusive,
            'service_charge_bp' => $source->service_charge_bp,
        ]);
        $order->setAttribute('business_date', $source->business_date);
        $order->number = OrderNumbers::next($source->tenant_id, $source->branch_id, $source->business_date->toDateString());
        $order->save();

        return $order;
    }

    /** Order totals from its lines as they are now (same rules as SaveOrder, no discount). */
    private function recalculate(Order $order): void
    {
        $items = OrderItem::query()->where('order_id', $order->id)->orderBy('line_no')->get();
        $totals = OrderCalculator::calculate(
            $items->map(fn (OrderItem $item): OrderLine => new OrderLine($item->unit_price_usd_cents, $item->modifiers_usd_cents, $item->qty))->values()->all(),
            null,
            $order->service_charge_bp,
            $order->tax_rate_bp,
            $order->tax_inclusive,
            $order->rate(),
            $order->khrRounding(),
        );

        $order->fill([
            'subtotal_usd_cents' => $totals->subtotalCents,
            'discount_usd_cents' => 0,
            'service_usd_cents' => $totals->serviceCents,
            'tax_usd_cents' => $totals->taxCents,
            'total_usd_cents' => $totals->totalCents,
            'total_khr' => $totals->totalKhr,
        ]);
    }

    /** Line totals carry no order discount here, so each is its gross. */
    private function retotalItems(Order $order): void
    {
        OrderItem::query()->where('order_id', $order->id)->update([
            'discount_usd_cents' => 0,
            'total_usd_cents' => DB::raw('(unit_price_usd_cents + modifiers_usd_cents) * qty'),
        ]);
    }
}
