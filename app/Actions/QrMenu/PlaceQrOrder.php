<?php

declare(strict_types=1);

namespace App\Actions\QrMenu;

use App\Actions\Orders\LinePricer;
use App\Actions\Orders\PricedLine;
use App\Data\Pos\OrderItemInput;
use App\Enums\ErrorCode;
use App\Enums\KitchenStatus;
use App\Enums\Module;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\OrderType;
use App\Enums\QrAcceptMode;
use App\Events\OrderCreated;
use App\Exceptions\ApiException;
use App\Models\DiningTable;
use App\Models\Order;
use App\Models\QrCode;
use App\Services\Money\ExchangeRate as Rate;
use App\Services\Money\OrderCalculator;
use App\Services\Pos\ClientIds;
use App\Services\Pos\OrderNumbers;
use App\Services\QrMenu\QrOrdering;
use App\Services\Time\BusinessDay;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * A customer orders from the QR menu. The server prices every line (QR menu
 * products only, no overrides, no discount) and creates an *open* order with
 * source `qr`, on the code's table if it has one. Staff see it on the POS
 * (`order.created`), check it and send it to the kitchen; payment is taken by
 * staff as usual. A shop that accepts QR orders automatically (`qr_settings.accept_mode`
 * = auto) gets it already sent to the kitchen. Idempotent by the order id the page generated.
 */
final readonly class PlaceQrOrder
{
    public const int MAX_LINES = 30;

    public const int MAX_QTY = 20;

    public function __construct(private LinePricer $pricer) {}

    /**
     * @param  list<OrderItemInput>  $items
     */
    public function handle(QrCode $qr, string $orderId, array $items, ?string $notes, string $clientKey): Order
    {
        $existing = Order::query()->find($orderId);

        if ($existing !== null) {
            return $existing->qr_code_id === $qr->id ? $existing : throw new ApiException(ErrorCode::IdConflict);
        }

        $qr->loadMissing('branch.tenant');
        $branch = $qr->branch;
        $tenant = $branch->tenant;

        if (! $qr->active || ! $tenant->isActive() || ! $tenant->hasModule(Module::QrMenu)) {
            throw new ApiException(ErrorCode::QrMenuUnavailable);
        }

        // BO-QR-Settings: branch switched off, closed, or about to close.
        if (! QrOrdering::isTakingOrders($branch)) {
            throw new ApiException(ErrorCode::QrOrderingClosed);
        }

        if ($items === [] || count($items) > self::MAX_LINES) {
            throw new ApiException(ErrorCode::ValidationFailed, errors: ['items' => [__('qr.cart_invalid')]]);
        }

        $this->throttle($qr, $clientKey);
        ClientIds::assertFree(Order::class, $orderId);

        $lines = $this->pricer->price($branch->id, $items, qrMenu: true);
        $now = CarbonImmutable::now()->utc();
        $rate = LinePricer::rateAt($now);
        $rounding = $tenant->khrRounding();

        $totals = OrderCalculator::calculate(
            array_map(fn (PricedLine $line) => $line->toOrderLine(), $lines),
            null,
            $tenant->service_charge_bp,
            $tenant->tax_rate_bp,
            $tenant->tax_inclusive,
            Rate::of($rate),
            $rounding,
        );

        $tableId = $this->tableId($qr);

        $autoAccept = ($tenant->qr_settings['accept_mode'] ?? null) === QrAcceptMode::Auto->value;

        return DB::transaction(function () use ($qr, $branch, $orderId, $notes, $lines, $totals, $now, $rate, $rounding, $tenant, $tableId, $autoAccept): Order {
            $order = new Order([
                'id' => $orderId,
                'branch_id' => $branch->id,
                'source' => OrderSource::Qr,
                'type' => $tableId !== null ? OrderType::DineIn : OrderType::Takeaway,
                'table_id' => $tableId,
                'qr_code_id' => $qr->id,
                'status' => $autoAccept ? OrderStatus::Sent : OrderStatus::Open,
                'sent_at' => $autoAccept ? $now : null,
                'notes' => $notes,
                'opened_at' => $now,
                'exchange_rate_snapshot' => $rate,
                'khr_rounding_unit' => $rounding->unit,
                'khr_rounding_mode' => $rounding->mode,
                'tax_rate_bp' => $tenant->tax_rate_bp,
                'tax_inclusive' => $tenant->tax_inclusive,
                'service_charge_bp' => $tenant->service_charge_bp,
                'subtotal_usd_cents' => $totals->subtotalCents,
                'discount_usd_cents' => $totals->discountCents,
                'service_usd_cents' => $totals->serviceCents,
                'tax_usd_cents' => $totals->taxCents,
                'total_usd_cents' => $totals->totalCents,
                'total_khr' => $totals->totalKhr,
            ]);

            $businessDate = BusinessDay::for($now, $branch->effectiveTimezone(), (string) $branch->business_day_cutoff)->toDateString();
            $order->setAttribute('business_date', $businessDate);
            $order->number = OrderNumbers::next($branch->tenant_id, $branch->id, $businessDate);
            $order->save();

            $lineTotals = $totals->lineTotalsCents();

            foreach ($lines as $i => $line) {
                $item = $order->items()->create([
                    ...$line->itemAttributes($i + 1, $totals->lineDiscountCents[$i], $lineTotals[$i]),
                    'kitchen_status' => $autoAccept ? KitchenStatus::Sent : KitchenStatus::Pending,
                    'sent_at' => $autoAccept ? $now : null,
                    'kitchen_updated_at' => $autoAccept ? $now : null,
                ]);

                foreach ($line->modifiers as $modifier) {
                    $item->modifiers()->create($modifier);
                }
            }

            event(OrderCreated::for($order));

            return $order;
        });
    }

    /** Orders per visitor and per code, so a sticker cannot be used to flood a shop. */
    private function throttle(QrCode $qr, string $clientKey): void
    {
        $decay = 10 * 60;

        foreach ([
            "qr-order:client:{$clientKey}" => (int) config('pos.qr_orders_per_client', 5),
            "qr-order:code:{$qr->id}" => (int) config('pos.qr_orders_per_code', 30),
        ] as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                throw new ApiException(ErrorCode::TooManyRequests, __('qr.too_many_orders'));
            }
        }

        RateLimiter::hit("qr-order:client:{$clientKey}", $decay);
        RateLimiter::hit("qr-order:code:{$qr->id}", $decay);
    }

    private function tableId(QrCode $qr): ?int
    {
        if ($qr->table_id === null || ! $qr->branch->tenant->hasModule(Module::Restaurant)) {
            return null;
        }

        $active = DiningTable::query()->whereKey($qr->table_id)->where('branch_id', $qr->branch_id)->where('active', true)->exists();

        return $active ? $qr->table_id : null;
    }
}
