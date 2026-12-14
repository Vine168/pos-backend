<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Staff;
use App\Services\Money\Money;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sales figures for the tenant in context, over business dates [from, to]
 * (inclusive), for one branch or all. Sales = paid or refunded orders; refunds
 * are counted on the order's business day. All amounts in USD cents.
 */
final readonly class SalesReport
{
    public function __construct(
        public string $from,
        public string $to,
        public ?int $branchId = null,
    ) {}

    /**
     * @return array{orders: int, gross_usd_cents: int, discount_usd_cents: int, service_usd_cents: int, tax_usd_cents: int, refunds_usd_cents: int, net_usd_cents: int, average_usd_cents: int, voided: int}
     */
    public function summary(): array
    {
        $row = $this->sales()->toBase()->selectRaw(
            'count(*) as orders, coalesce(sum(total_usd_cents), 0) as gross, coalesce(sum(discount_usd_cents), 0) as discounts,
             coalesce(sum(service_usd_cents), 0) as service, coalesce(sum(tax_usd_cents), 0) as tax, coalesce(sum(refunded_usd_cents), 0) as refunds'
        )->first();

        $orders = (int) ($row->orders ?? 0);
        $gross = (int) ($row->gross ?? 0);

        return [
            'orders' => $orders,
            'gross_usd_cents' => $gross,
            'discount_usd_cents' => (int) ($row->discounts ?? 0),
            'service_usd_cents' => (int) ($row->service ?? 0),
            'tax_usd_cents' => (int) ($row->tax ?? 0),
            'refunds_usd_cents' => (int) ($row->refunds ?? 0),
            'net_usd_cents' => $gross - (int) ($row->refunds ?? 0),
            'average_usd_cents' => $orders === 0 ? 0 : Money::divide($gross, $orders),
            'voided' => $this->orders()->where('status', OrderStatus::Voided)->count(),
        ];
    }

    /**
     * @return list<array{business_date: string, orders: int, gross_usd_cents: int, refunds_usd_cents: int, net_usd_cents: int}>
     */
    public function daily(): array
    {
        return $this->sales()->toBase()
            ->selectRaw('business_date, count(*) as orders, coalesce(sum(total_usd_cents), 0) as gross, coalesce(sum(refunded_usd_cents), 0) as refunds')
            ->groupBy('business_date')
            ->orderBy('business_date')
            ->get()
            ->map(fn (object $row): array => [
                'business_date' => substr((string) $row->business_date, 0, 10),
                'orders' => (int) $row->orders,
                'gross_usd_cents' => (int) $row->gross,
                'refunds_usd_cents' => (int) $row->refunds,
                'net_usd_cents' => (int) $row->gross - (int) $row->refunds,
            ])->values()->all();
    }

    /**
     * Best sellers first. Names are the snapshot on the order lines.
     *
     * @return list<array{product_id: int|null, name: string, qty: int, sales_usd_cents: int}>
     */
    public function byItem(?string $locale = null, ?int $limit = null): array
    {
        $locale ??= app()->getLocale();

        return OrderItem::query()->toBase()
            ->join('orders', 'orders.id', '=', 'order_items.order_id')
            ->whereIn('orders.id', $this->sales()->select('orders.id'))
            ->selectRaw(
                "order_items.product_id, coalesce(max(order_items.name->>?), max(order_items.name->>'en')) as name,
                 sum(order_items.qty) as qty, sum(order_items.total_usd_cents) as sales",
                [$locale],
            )
            ->groupBy('order_items.product_id')
            ->orderByDesc('sales')
            ->when($limit !== null, fn ($q) => $q->limit((int) $limit))
            ->get()
            ->map(fn (object $row): array => [
                'product_id' => $row->product_id !== null ? (int) $row->product_id : null,
                'name' => (string) $row->name,
                'qty' => (int) $row->qty,
                'sales_usd_cents' => (int) $row->sales,
            ])->values()->all();
    }

    /**
     * @return list<array{staff_id: int|null, name: string, orders: int, sales_usd_cents: int}>
     */
    public function byStaff(): array
    {
        $rows = $this->sales()->toBase()
            ->selectRaw('staff_id, count(*) as orders, coalesce(sum(total_usd_cents), 0) as sales')
            ->groupBy('staff_id')
            ->orderByDesc('sales')
            ->get();

        $names = Staff::withTrashed()->whereIn('id', $rows->pluck('staff_id')->filter()->all())->pluck('name', 'id');

        return $rows->map(fn (object $row): array => [
            'staff_id' => $row->staff_id !== null ? (int) $row->staff_id : null,
            'name' => $row->staff_id !== null ? (string) ($names[$row->staff_id] ?? '#'.$row->staff_id) : '—',
            'orders' => (int) $row->orders,
            'sales_usd_cents' => (int) $row->sales,
        ])->values()->all();
    }

    /**
     * Confirmed payments of the period's sales, per method.
     *
     * @return list<array{method: string, payments: int, amount_usd_cents: int}>
     */
    public function byPaymentMethod(): array
    {
        return Payment::query()->toBase()
            ->where('status', PaymentStatus::Confirmed->value)
            ->whereIn('order_id', $this->sales()->select('orders.id'))
            ->selectRaw('method, count(*) as payments, coalesce(sum(amount_usd_cents), 0) as amount')
            ->groupBy('method')
            ->orderByDesc('amount')
            ->get()
            ->map(fn (object $row): array => [
                'method' => (string) $row->method,
                'payments' => (int) $row->payments,
                'amount_usd_cents' => (int) $row->amount,
            ])->values()->all();
    }

    /** @return Builder<Order> */
    private function orders(): Builder
    {
        return Order::query()
            ->whereBetween('orders.business_date', [$this->from, $this->to])
            ->when($this->branchId !== null, fn (Builder $q) => $q->where('orders.branch_id', $this->branchId));
    }

    /** @return Builder<Order> */
    private function sales(): Builder
    {
        return $this->orders()->whereIn('orders.status', [OrderStatus::Paid->value, OrderStatus::Refunded->value]);
    }
}
