<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Data\Pos\OrderInput;
use App\Data\Pos\OrderItemInput;
use App\Data\Pos\SavedOrder;
use App\Enums\ErrorCode;
use App\Enums\KitchenStatus;
use App\Enums\Module;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Events\OrderCreated;
use App\Events\OrderUpdated;
use App\Exceptions\ApiException;
use App\Models\DiningTable;
use App\Models\ExchangeRate;
use App\Models\Modifier;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\Staff;
use App\Services\Audit\AuditLogger;
use App\Services\Money\ExchangeRate as Rate;
use App\Services\Money\OrderCalculator;
use App\Services\Money\OrderTotals;
use App\Services\Pos\ClientIds;
use App\Services\Pos\ManagerApproval;
use App\Services\Pos\PosContext;
use App\Services\Time\BusinessDay;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Creates an order, or replaces the lines of an open one, from what the POS sends.
 *
 * - Idempotent by the POS-generated order id: retries return the same order.
 * - The server prices every line from the catalog (branch price included) and
 *   computes all totals; a different client price is refused unless it is an
 *   explicit price override, which needs a manager.
 * - Lines already on the order keep their price (no re-pricing mid-order).
 * - Rate, rounding, tax and service charge are snapshotted when the order is created.
 * - Paid/voided/refunded orders are returned unchanged; orders with payments cannot change.
 * - Lines already sent to the kitchen cannot change; removing one or lowering its
 *   qty is an item void, which needs a manager and is audited.
 */
final readonly class SaveOrder
{
    public function __construct(
        private ManagerApproval $approvals,
        private AuditLogger $audit,
    ) {}

    public function handle(PosContext $context, OrderInput $input): SavedOrder
    {
        try {
            return $this->save($context, $input);
        } catch (UniqueConstraintViolationException) {
            // Two requests with the same new order id raced; the other one won.
            return $this->save($context, $input);
        }
    }

    private function save(PosContext $context, OrderInput $input): SavedOrder
    {
        $existing = Order::query()->with('items.modifiers')->find($input->id);

        if ($existing === null) {
            ClientIds::assertFree(Order::class, $input->id);
        } else {
            if ($existing->branch_id !== $context->branch->id) {
                throw new ApiException(ErrorCode::IdConflict);
            }

            if ($existing->isClosed()) {
                return new SavedOrder($existing, false);
            }

            $this->assertEditable($existing, $input->version);
        }

        $tenant = $context->branch->tenant;
        $openedAt = $existing !== null ? CarbonImmutable::instance($existing->opened_at) : $this->openedAt($input);

        $rate = $existing->exchange_rate_snapshot ?? $this->rateAt($openedAt);
        $rounding = $existing?->khrRounding() ?? $tenant->khrRounding();
        $taxBp = $existing->tax_rate_bp ?? $tenant->tax_rate_bp;
        $taxInclusive = $existing->tax_inclusive ?? $tenant->tax_inclusive;
        $serviceBp = $existing->service_charge_bp ?? $tenant->service_charge_bp;

        $this->assertTable($context, $input->tableId);
        $lines = $this->priceLines($context, $input, $existing);
        $itemVoids = $this->sentLineVoids($existing, $input);

        $totals = OrderCalculator::calculate(
            array_map(fn (PricedLine $line) => $line->toOrderLine(), $lines),
            $input->discount,
            $serviceBp,
            $taxBp,
            $taxInclusive,
            Rate::of($rate),
            $rounding,
        );

        [$discountChanged, $discountNeedsApproval] = $this->discountState($input, $existing, $totals, $tenant->cashier_discount_limit_bp);
        $overrides = array_filter($lines, fn (PricedLine $line): bool => $line->newOverride);

        $approver = $discountNeedsApproval || $overrides !== [] || $itemVoids !== []
            ? $this->approvals->resolve($context, $input->approval)
            : null;

        return DB::transaction(function () use ($context, $input, $existing, $openedAt, $rate, $rounding, $taxBp, $taxInclusive, $serviceBp, $lines, $totals, $discountChanged, $discountNeedsApproval, $overrides, $itemVoids, $approver): SavedOrder {
            if ($existing !== null) {
                $order = Order::query()->lockForUpdate()->findOrFail($existing->id);

                if ($order->version !== $existing->version || ! $order->isEditable()) {
                    throw new ApiException(ErrorCode::OrderVersionConflict);
                }

                $order->version++;
            } else {
                $order = new Order([
                    'id' => $input->id,
                    'branch_id' => $context->branch->id,
                    'device_id' => $context->device->id,
                    'staff_id' => $context->staff->id,
                    'shift_id' => $context->openShift()?->id,
                    'source' => OrderSource::Pos,
                    'status' => OrderStatus::Open,
                    'opened_at' => $openedAt,
                    'exchange_rate_snapshot' => $rate,
                    'khr_rounding_unit' => $rounding->unit,
                    'khr_rounding_mode' => $rounding->mode,
                    'tax_rate_bp' => $taxBp,
                    'tax_inclusive' => $taxInclusive,
                    'service_charge_bp' => $serviceBp,
                ]);

                $businessDate = BusinessDay::for($openedAt, $context->branch->effectiveTimezone(), (string) $context->branch->business_day_cutoff);
                $order->setAttribute('business_date', $businessDate->toDateString());
                $order->number = $this->nextNumber($context->branch->tenant_id, $context->branch->id, $businessDate->toDateString());
            }

            $sending = $input->sendToKitchen && $lines !== [];

            $order->fill([
                'type' => $input->type,
                'table_id' => $input->tableId,
                'notes' => $input->notes,
                'subtotal_usd_cents' => $totals->subtotalCents,
                'discount_usd_cents' => $totals->discountCents,
                'service_usd_cents' => $totals->serviceCents,
                'tax_usd_cents' => $totals->taxCents,
                'total_usd_cents' => $totals->totalCents,
                'total_khr' => $totals->totalKhr,
                'discount_type' => $input->discount?->type,
                'discount_value' => $input->discount?->value,
                'discount_reason' => $input->discount !== null ? $input->discountReason : null,
                'discount_approved_by' => match (true) {
                    $input->discount === null => null,
                    $discountNeedsApproval => $approver?->id,
                    $discountChanged => null,
                    default => $existing?->discount_approved_by,
                },
            ]);

            if ($sending && $order->status === OrderStatus::Open) {
                $order->status = OrderStatus::Sent;
                $order->sent_at = Date::now();
            }

            $order->save();

            $this->replaceItems($order, $lines, $totals, $sending, $approver);

            foreach ($overrides as $line) {
                $this->audit->log('order.price_overridden', $order, $context->staff, [
                    'item_id' => $line->input->id,
                    'product_id' => $line->input->productId,
                    'catalog_unit_price_usd_cents' => $line->catalogUnitPriceCents,
                    'unit_price_usd_cents' => $line->unitPriceCents,
                ], $context->branch->id, $approver);
            }

            foreach ($itemVoids as [$item, $qty]) {
                $this->audit->log('order.item_voided', $order, $context->staff, [
                    'item_id' => $item->id,
                    'product_id' => $item->product_id,
                    'name' => $item->name,
                    'qty' => $qty,
                    'remaining_qty' => $item->qty - $qty,
                    'kitchen_status' => $item->kitchen_status->value,
                    'unit_price_usd_cents' => $item->unit_price_usd_cents,
                    'modifiers_usd_cents' => $item->modifiers_usd_cents,
                ], $context->branch->id, $approver);
            }

            if ($discountChanged && $input->discount !== null) {
                $this->audit->log('order.discount_applied', $order, $context->staff, [
                    'type' => $input->discount->type->value,
                    'value' => $input->discount->value,
                    'amount_usd_cents' => $totals->discountCents,
                    'reason' => $input->discountReason,
                ], $context->branch->id, $discountNeedsApproval ? $approver : null);
            }

            event($existing === null ? OrderCreated::for($order) : OrderUpdated::for($order));

            return new SavedOrder($order->load(['items.modifiers', 'payments']), $existing === null);
        });
    }

    private function assertEditable(Order $order, ?int $version): void
    {
        if (! $order->isEditable()) {
            throw new ApiException(ErrorCode::OrderNotEditable);
        }

        if ($version !== null && $version !== $order->version) {
            throw new ApiException(ErrorCode::OrderVersionConflict);
        }
    }

    private function assertTable(PosContext $context, ?int $tableId): void
    {
        if ($tableId === null) {
            return;
        }

        if (! $context->branch->tenant->hasModule(Module::Restaurant)) {
            throw new ApiException(ErrorCode::ModuleNotEnabled);
        }

        $exists = DiningTable::query()
            ->whereKey($tableId)
            ->where('branch_id', $context->branch->id)
            ->where('active', true)
            ->exists();

        if (! $exists) {
            throw new ApiException(ErrorCode::TableNotFound, errors: ['table_id' => [__('errors.table_not_found')]]);
        }
    }

    private function openedAt(OrderInput $input): CarbonImmutable
    {
        $now = CarbonImmutable::now()->utc();

        return $input->openedAt === null || $input->openedAt->gt($now) ? $now : $input->openedAt;
    }

    /** The rate in effect when the order was opened (offline orders keep their rate). */
    private function rateAt(CarbonImmutable $moment): int
    {
        $rate = ExchangeRate::query()->where('effective_from', '<=', $moment)->latestFirst()->first()
            ?? ExchangeRate::query()->orderBy('effective_from')->orderBy('id')->first()
            ?? throw new ApiException(ErrorCode::ExchangeRateNotSet);

        return $rate->usd_to_khr;
    }

    /**
     * @return list<PricedLine>
     */
    private function priceLines(PosContext $context, OrderInput $input, ?Order $existing): array
    {
        $productIds = array_values(array_unique(array_map(fn (OrderItemInput $i): int => $i->productId, $input->items)));
        $modifierIds = array_values(array_unique(array_merge([], ...array_map(fn (OrderItemInput $i): array => $i->modifierIds, $input->items))));

        /** @var Collection<int, Product> $products */
        $products = Product::query()
            ->with(['variants', 'modifierGroups', 'branchSettings' => fn ($q) => $q->where('branch_id', $context->branch->id)])
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        /** @var Collection<int, Modifier> $modifiers */
        $modifiers = Modifier::query()->whereIn('id', $modifierIds)->get()->keyBy('id');

        $lines = [];

        foreach ($input->items as $index => $item) {
            $kept = $this->keptLine($index, $existing, $item);
            $lines[] = $kept ?? $this->priceNewLine($index, $item, $products->get($item->productId), $modifiers);
        }

        return $lines;
    }

    /** A line already on the order with the same product, variant and options keeps its prices. */
    private function keptLine(int $index, ?Order $existing, OrderItemInput $item): ?PricedLine
    {
        /** @var OrderItem|null $old */
        $old = $existing?->items->firstWhere('id', $item->id);

        if ($old !== null && $old->isWithKitchen() && ! $this->sameSentLine($old, $item)) {
            throw new ApiException(ErrorCode::ItemAlreadySent, errors: [
                "items.{$index}" => [__('errors.item_already_sent')],
            ]);
        }

        if ($old === null || $old->product_id !== $item->productId || $old->variant_id !== $item->variantId) {
            return null;
        }

        $oldModifierIds = $old->modifiers->pluck('modifier_id')->map(fn (mixed $id): int => (int) $id)->sort()->values()->all();

        if ($oldModifierIds !== $item->sortedModifierIds()) {
            return null;
        }

        if ($item->priceOverride && $item->unitPriceUsdCents !== $old->unit_price_usd_cents) {
            return null;
        }

        return new PricedLine(
            input: $item,
            name: $old->name,
            variantName: $old->variant_name,
            unitPriceCents: $old->unit_price_usd_cents,
            catalogUnitPriceCents: $old->catalog_unit_price_usd_cents,
            priceOverridden: $old->price_overridden,
            priceOverrideApprovedBy: $old->price_override_approved_by,
            newOverride: false,
            modifiersCents: $old->modifiers_usd_cents,
            modifiers: $old->modifiers->map(fn ($m): array => [
                'modifier_id' => $m->modifier_id,
                'name' => $m->name,
                'price_usd_cents' => $m->price_usd_cents,
            ])->values()->all(),
            kitchenStatus: $old->kitchen_status,
        );
    }

    /** A sent line may only stay as it is or lose some of its qty (an item void). */
    private function sameSentLine(OrderItem $old, OrderItemInput $item): bool
    {
        $oldModifierIds = $old->modifiers->pluck('modifier_id')->map(fn (mixed $id): int => (int) $id)->sort()->values()->all();

        return $old->product_id === $item->productId
            && $old->variant_id === $item->variantId
            && $oldModifierIds === $item->sortedModifierIds()
            && $item->qty <= $old->qty
            && (string) $old->notes === (string) $item->notes
            && ($item->unitPriceUsdCents === null || $item->unitPriceUsdCents === $old->unit_price_usd_cents);
    }

    /**
     * Sent lines the POS removed or reduced, with the qty taken off.
     *
     * @return list<array{0: OrderItem, 1: int}>
     */
    private function sentLineVoids(?Order $existing, OrderInput $input): array
    {
        if ($existing === null) {
            return [];
        }

        $qty = [];

        foreach ($input->items as $item) {
            $qty[$item->id] = $item->qty;
        }

        $voids = [];

        foreach ($existing->items as $old) {
            $left = $qty[$old->id] ?? 0;

            if ($old->isWithKitchen() && $left < $old->qty) {
                $voids[] = [$old, $old->qty - $left];
            }
        }

        return $voids;
    }

    /**
     * @param  Collection<int, Modifier>  $modifiers
     */
    private function priceNewLine(int $index, OrderItemInput $item, ?Product $product, Collection $modifiers): PricedLine
    {
        $unavailable = fn (): ApiException => new ApiException(ErrorCode::ProductUnavailable, errors: [
            "items.{$index}.product_id" => [__('errors.product_unavailable')],
        ]);

        if ($product === null || ! $product->active) {
            throw $unavailable();
        }

        $setting = $product->branchSettings->first();

        if ($setting !== null && ! $setting->available) {
            throw $unavailable();
        }

        $variant = null;

        if ($item->variantId !== null) {
            $variant = $product->variants->firstWhere('id', $item->variantId);

            if ($variant === null || ! $variant->active) {
                throw $unavailable();
            }
        }

        $catalogPrice = ($setting->price_usd_cents_override ?? $product->price_usd_cents) + ($variant->price_delta_usd_cents ?? 0);
        [$modifiersCents, $modifierSnapshots] = $this->priceModifiers($index, $item, $product, $modifiers);

        $unitPrice = $catalogPrice;
        $override = false;

        if ($item->unitPriceUsdCents !== null && $item->unitPriceUsdCents !== $catalogPrice) {
            if (! $item->priceOverride) {
                throw new ApiException(ErrorCode::PriceMismatch, errors: [
                    "items.{$index}.unit_price_usd_cents" => [__('errors.price_mismatch')],
                ]);
            }

            $unitPrice = $item->unitPriceUsdCents;
            $override = true;
        }

        return new PricedLine(
            input: $item,
            name: $product->name,
            variantName: $variant?->name,
            unitPriceCents: $unitPrice,
            catalogUnitPriceCents: $catalogPrice,
            priceOverridden: $override,
            priceOverrideApprovedBy: null,
            newOverride: $override,
            modifiersCents: $modifiersCents,
            modifiers: $modifierSnapshots,
            kitchenStatus: KitchenStatus::Pending,
        );
    }

    /**
     * Checks the chosen options against the product's modifier groups (offered,
     * active, min/max per group) and prices them at the current catalog price.
     *
     * @param  Collection<int, Modifier>  $modifiers
     * @return array{0: int, 1: list<array{modifier_id: int|null, name: array<string, string>, price_usd_cents: int}>}
     */
    private function priceModifiers(int $index, OrderItemInput $item, Product $product, Collection $modifiers): array
    {
        $invalid = fn (): ApiException => new ApiException(ErrorCode::InvalidModifiers, errors: [
            "items.{$index}.modifier_ids" => [__('errors.invalid_modifiers')],
        ]);

        $groups = $product->modifierGroups->keyBy('id');
        $counts = [];
        $total = 0;
        $snapshots = [];

        foreach ($item->modifierIds as $id) {
            $modifier = $modifiers->get($id);

            if ($modifier === null || ! $modifier->active || ! $groups->has($modifier->modifier_group_id)) {
                throw $invalid();
            }

            $counts[$modifier->modifier_group_id] = ($counts[$modifier->modifier_group_id] ?? 0) + 1;
            $total += $modifier->price_usd_cents;
            $snapshots[] = ['modifier_id' => $modifier->id, 'name' => $modifier->name, 'price_usd_cents' => $modifier->price_usd_cents];
        }

        foreach ($groups as $group) {
            $count = $counts[$group->id] ?? 0;
            $min = max($group->min_select, $group->required ? 1 : 0);

            if ($count < $min || ($group->max_select > 0 && $count > $group->max_select)) {
                throw $invalid();
            }
        }

        return [$total, $snapshots];
    }

    /**
     * @return array{0: bool, 1: bool} [discount changed, needs manager approval]
     */
    private function discountState(OrderInput $input, ?Order $existing, OrderTotals $totals, int $cashierLimitBp): array
    {
        $discount = $input->discount;

        if ($discount === null) {
            return [false, false];
        }

        $changed = $existing === null
            || $existing->discount_type !== $discount->type
            || $existing->discount_value !== $discount->value;

        $overLimit = $discount->basisPointsOf($totals->subtotalCents) > $cashierLimitBp;
        $alreadyApproved = ! $changed && $existing->discount_approved_by !== null;

        return [$changed, $overLimit && ! $alreadyApproved];
    }

    /**
     * Next order number for the branch's business day, atomically (the row lock
     * is held until the transaction commits, so numbers never repeat).
     */
    private function nextNumber(int $tenantId, int $branchId, string $businessDate): int
    {
        $row = DB::selectOne(
            'insert into order_number_sequences (tenant_id, branch_id, business_date, last_number) values (?, ?, ?, 1)
             on conflict (branch_id, business_date) do update set last_number = order_number_sequences.last_number + 1
             returning last_number',
            [$tenantId, $branchId, $businessDate],
        );

        return (int) $row->last_number;
    }

    /**
     * @param  list<PricedLine>  $lines
     */
    private function replaceItems(Order $order, array $lines, OrderTotals $totals, bool $sending, ?Staff $approver): void
    {
        // Kitchen progress as it is now (the kitchen may have moved a line since
        // the order was read; it does not bump the order version).
        $kitchen = OrderItem::query()
            ->where('order_id', $order->id)
            ->get(['id', 'kitchen_status', 'sent_at', 'kitchen_updated_at'])
            ->keyBy('id');

        $order->items()->delete();

        $lineTotals = $totals->lineTotalsCents();
        $now = Date::now();

        foreach ($lines as $i => $line) {
            $current = $kitchen->get($line->input->id);

            [$status, $sentAt, $kitchenUpdatedAt] = match (true) {
                $current !== null && $current->isWithKitchen() => [$current->kitchen_status, $current->sent_at, $current->kitchen_updated_at],
                $sending && $line->kitchenStatus === KitchenStatus::Pending => [KitchenStatus::Sent, $now, $now],
                default => [$line->kitchenStatus, null, null],
            };

            /** @var OrderItem $item */
            $item = $order->items()->create([
                'id' => $line->input->id,
                'product_id' => $line->input->productId,
                'variant_id' => $line->input->variantId,
                'name' => $line->name,
                'variant_name' => $line->variantName,
                'qty' => $line->input->qty,
                'unit_price_usd_cents' => $line->unitPriceCents,
                'catalog_unit_price_usd_cents' => $line->catalogUnitPriceCents,
                'price_overridden' => $line->priceOverridden,
                'price_override_approved_by' => $line->newOverride ? $approver?->id : $line->priceOverrideApprovedBy,
                'modifiers_usd_cents' => $line->modifiersCents,
                'discount_usd_cents' => $totals->lineDiscountCents[$i],
                'total_usd_cents' => $lineTotals[$i],
                'notes' => $line->input->notes,
                'kitchen_status' => $status,
                'sent_at' => $sentAt,
                'kitchen_updated_at' => $kitchenUpdatedAt,
                'line_no' => $i + 1,
            ]);

            foreach ($line->modifiers as $modifier) {
                $item->modifiers()->create($modifier);
            }
        }
    }
}
