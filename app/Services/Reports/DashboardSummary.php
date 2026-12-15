<?php

declare(strict_types=1);

namespace App\Services\Reports;

use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\StockItemMovementType;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\Shift;
use App\Models\StockItemMovement;
use App\Models\StockLevel;
use App\Models\TelegramSetting;
use App\Models\Tenant;
use App\Services\Telegram\DailySummaryMessage;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;

/**
 * Figures for the back office home (BO-Dashboard) for the tenant in context:
 * one period (today, 7 or 30 days ending on a business date) against the one
 * before it — today against the same weekday last week. Amounts in USD cents.
 */
final readonly class DashboardSummary
{
    public const array PERIODS = ['today' => 1, '7d' => 7, '30d' => 30];

    /** A device not heard from for this long shows as offline. */
    public const int OFFLINE_AFTER_MINUTES = Device::OFFLINE_AFTER_MINUTES;

    public string $from;

    public string $to;

    public string $compareFrom;

    public string $compareTo;

    public function __construct(
        public Tenant $tenant,
        public string $period,
        string $endDate,
        public ?int $branchId = null,
    ) {
        $days = self::PERIODS[$period] ?? 1;
        $end = CarbonImmutable::parse($endDate);

        $this->to = $end->toDateString();
        $this->from = $end->subDays($days - 1)->toDateString();
        // A single day compares with the same weekday a week earlier (shops are weekly).
        $shift = $days === 1 ? 7 : $days;
        $this->compareTo = $end->subDays($shift)->toDateString();
        $this->compareFrom = $end->subDays($shift + $days - 1)->toDateString();
    }

    public function isSingleDay(): bool
    {
        return $this->from === $this->to;
    }

    /**
     * @return array{net: int, net_before: int, orders: int, orders_before: int, average: int, refunds: int, refunds_count: int, refunds_before: int, voids: int}
     */
    public function kpis(): array
    {
        $now = new SalesReport($this->from, $this->to, $this->branchId);
        $before = new SalesReport($this->compareFrom, $this->compareTo, $this->branchId);
        $a = $now->summary();
        $b = $before->summary();

        return [
            'net' => $a['net_usd_cents'],
            'net_before' => $b['net_usd_cents'],
            'orders' => $a['orders'],
            'orders_before' => $b['orders'],
            'average' => $a['average_usd_cents'],
            'refunds' => $a['refunds_usd_cents'],
            'refunds_count' => $this->sales($this->from, $this->to)->where('refunded_usd_cents', '>', 0)->count(),
            'refunds_before' => $b['refunds_usd_cents'],
            'voids' => $a['voided'],
            'margin' => self::margin($a['net_usd_cents'], $this->cogs($this->from, $this->to)),
            'margin_before' => self::margin($b['net_usd_cents'], $this->cogs($this->compareFrom, $this->compareTo)),
        ];
    }

    /** Gross margin in tenths of a percent, or null when nothing sold has a recipe cost. */
    public static function margin(int $net, int $cogs): ?int
    {
        if ($net <= 0 || $cogs <= 0) {
            return null;
        }

        return (int) round(($net - $cogs) / $net * 1000);
    }

    /** Recipe cost of what sold: the stock items paid orders took out, at their cost then. */
    private function cogs(string $from, string $to): int
    {
        return (int) -StockItemMovement::query()
            ->where('type', StockItemMovementType::Sale)
            ->whereIn('order_id', $this->sales($from, $to)->select('orders.id'))
            ->sum('value_usd_cents');
    }

    /**
     * Sales per hour of the day (one day) or per day (longer periods), with the
     * comparison period lined up bar by bar.
     *
     * @return list<array{label: string, now: int, before: int}>
     */
    public function trend(): array
    {
        if ($this->isSingleDay()) {
            $now = $this->hourly($this->from);
            $before = $this->hourly($this->compareFrom);
            $hours = array_keys($now + $before);
            $first = min([6, ...$hours]);
            $last = max([21, ...$hours]);

            return array_map(fn (int $h): array => [
                'label' => (string) $h,
                'now' => $now[$h] ?? 0,
                'before' => $before[$h] ?? 0,
            ], range($first, $last));
        }

        $now = $this->daily($this->from, $this->to);
        $before = array_values($this->daily($this->compareFrom, $this->compareTo));
        $rows = [];
        $i = 0;

        for ($d = CarbonImmutable::parse($this->from); $d->toDateString() <= $this->to; $d = $d->addDay()) {
            $rows[] = ['label' => $d->toDateString(), 'now' => $now[$d->toDateString()] ?? 0, 'before' => $before[$i] ?? 0];
            $i++;
        }

        return $rows;
    }

    /**
     * Confirmed payments split the way the board shows them: KHQR, cash in
     * dollars, cash in riel (valued at each sale's rate), card, other.
     *
     * @return list<array{key: string, amount: int, share: int}>
     */
    public function payments(): array
    {
        $row = Payment::query()->toBase()
            ->where('status', PaymentStatus::Confirmed->value)
            ->whereIn('order_id', $this->sales($this->from, $this->to)->select('orders.id'))
            ->selectRaw(
                "coalesce(sum(case when method = 'khqr' then amount_usd_cents end), 0) as khqr,
                 coalesce(sum(case when method = 'cash' then amount_usd_cents end), 0) as cash,
                 coalesce(sum(case when method = 'cash' and exchange_rate_snapshot > 0
                     then least(amount_usd_cents, round(amount_khr * 100.0 / exchange_rate_snapshot)) end), 0) as cash_riel,
                 coalesce(sum(case when method = 'card' then amount_usd_cents end), 0) as card,
                 coalesce(sum(case when method = 'other' then amount_usd_cents end), 0) as other"
            )->first();

        $riel = (int) ($row->cash_riel ?? 0);
        $amounts = [
            PaymentMethod::Khqr->value => (int) ($row->khqr ?? 0),
            'cash_usd' => (int) ($row->cash ?? 0) - $riel,
            'cash_khr' => $riel,
            PaymentMethod::Card->value => (int) ($row->card ?? 0),
            PaymentMethod::Other->value => (int) ($row->other ?? 0),
        ];

        return $this->shares(array_filter($amounts, fn (int $amount, string $key): bool => $amount > 0 || in_array($key, ['khqr', 'cash_usd', 'cash_khr'], true), ARRAY_FILTER_USE_BOTH));
    }

    /**
     * Best sellers with both names and the change against the comparison period.
     *
     * @return list<array{name_en: string, name_km: string|null, qty: int, sales: int, change: int|null}>
     */
    public function topItems(int $limit = 5): array
    {
        $rows = $this->items($this->from, $this->to)->limit($limit)->get();
        $before = $this->items($this->compareFrom, $this->compareTo)
            ->whereIn('order_items.product_id', $rows->pluck('product_id')->filter()->all())
            ->pluck('sales', 'product_id');

        return $rows->map(fn (object $row): array => [
            'name_en' => (string) ($row->name_en ?? $row->name_km ?? ''),
            'name_km' => $row->name_km !== null && $row->name_km !== $row->name_en ? (string) $row->name_km : null,
            'qty' => (int) $row->qty,
            'sales' => (int) $row->sales,
            'change' => self::change((int) $row->sales, (int) ($before[$row->product_id] ?? 0)),
        ])->values()->all();
    }

    /**
     * @return list<array{key: string, orders: int, amount: int, share: int, average: int}>
     */
    public function bySource(): array
    {
        $rows = $this->sales($this->from, $this->to)->toBase()
            ->selectRaw('source, count(*) as orders, coalesce(sum(total_usd_cents - refunded_usd_cents), 0) as amount')
            ->groupBy('source')->get()->keyBy('source');

        $amounts = [];
        $orders = [];

        foreach ([OrderSource::Pos, OrderSource::Qr, OrderSource::Waiter] as $source) {
            $amounts[$source->value] = (int) ($rows[$source->value]->amount ?? 0);
            $orders[$source->value] = (int) ($rows[$source->value]->orders ?? 0);
        }

        $totalOrders = array_sum($orders);

        return array_map(fn (array $row): array => $row + [
            'orders' => $orders[$row['key']],
            'average' => $orders[$row['key']] === 0 ? 0 : intdiv($row['amount'], $orders[$row['key']]),
            'order_share' => $totalOrders === 0 ? 0 : (int) round($orders[$row['key']] * 100 / $totalOrders),
        ], $this->shares($amounts));
    }

    /**
     * Each branch's sales and its devices (all-branches view only).
     *
     * @return list<array{id: int, name: string, sales: int, orders: int, online: int, offline: int}>
     */
    public function branches(): array
    {
        $sales = Order::query()->toBase()
            ->whereBetween('business_date', [$this->from, $this->to])
            ->whereIn('status', [OrderStatus::Paid->value, OrderStatus::Refunded->value])
            ->selectRaw('branch_id, count(*) as orders, coalesce(sum(total_usd_cents - refunded_usd_cents), 0) as sales')
            ->groupBy('branch_id')->get()->keyBy('branch_id');

        $cutoff = Date::now()->subMinutes(self::OFFLINE_AFTER_MINUTES);
        $devices = $this->activeDevices()->get(['branch_id', 'last_seen_at'])->groupBy('branch_id');

        return Branch::query()->orderBy('name')->get(['id', 'name'])->map(function (Branch $branch) use ($sales, $devices, $cutoff): array {
            $list = $devices->get($branch->id) ?? collect();
            $online = $list->filter(fn (Device $d): bool => $d->last_seen_at !== null && $d->last_seen_at->greaterThanOrEqualTo($cutoff))->count();

            return [
                'id' => $branch->id,
                'name' => $branch->name,
                'sales' => (int) ($sales[$branch->id]->sales ?? 0),
                'orders' => (int) ($sales[$branch->id]->orders ?? 0),
                'online' => $online,
                'offline' => $list->count() - $online,
            ];
        })->values()->all();
    }

    /**
     * Things to look at now: items at or below their low-stock level, cash
     * differences on today's closed shifts, devices that stopped syncing.
     *
     * @return array{low_stock: array{name: string, qty: int, more: int}|null, variance: array{device: string, staff: string|null, usd: int, khr: int}|null, offline: array{device: string, branch: string, since: \Illuminate\Support\Carbon|null, more: int}|null}
     */
    public function alerts(): array
    {
        $low = StockLevel::query()
            ->with('product:id,name')
            ->whereNotNull('low_stock_threshold')
            ->whereColumn('qty', '<=', 'low_stock_threshold')
            ->when($this->branchId !== null, fn (Builder $q) => $q->where('branch_id', $this->branchId))
            ->orderBy('qty')
            ->get();

        $shift = Shift::query()
            ->with(['device:id,name', 'closer:id,name'])
            ->where('business_date', $this->to)
            ->whereNotNull('closed_at')
            ->where('variance_total_usd_cents', '!=', 0)
            ->when($this->branchId !== null, fn (Builder $q) => $q->where('branch_id', $this->branchId))
            ->latest('closed_at')
            ->first();

        $offline = $this->activeDevices()
            ->with('branch:id,name')
            ->where(fn (Builder $q) => $q->whereNull('last_seen_at')->orWhere('last_seen_at', '<', Date::now()->subMinutes(self::OFFLINE_AFTER_MINUTES)))
            ->orderBy('last_seen_at')
            ->get();

        $first = $low->first();
        $device = $offline->first();

        return [
            'low_stock' => $first === null ? null : [
                'name' => $first->product?->translate('name') ?? '—',
                'qty' => (int) $first->qty,
                'more' => $low->count() - 1,
            ],
            'variance' => $shift === null ? null : [
                'device' => $shift->device->name ?? '—',
                'staff' => $shift->closer?->name,
                'usd' => (int) $shift->variance_usd_cents,
                'khr' => (int) $shift->variance_khr,
            ],
            'offline' => $device === null ? null : [
                'device' => $device->name,
                'branch' => $device->branch->name ?? '',
                'since' => $device->last_seen_at,
                'more' => $offline->count() - 1,
            ],
        ];
    }

    /**
     * The end-of-day Telegram message for the shown branch (or the first one
     * that sends it), as plain text, and whether it already went out.
     *
     * @return array{text: string, sent: bool, time: string}|null
     */
    public function telegram(): ?array
    {
        $setting = TelegramSetting::query()
            ->with('branch.tenant')
            ->where('enabled', true)
            ->when($this->branchId !== null, fn (Builder $q) => $q->where('branch_id', $this->branchId))
            ->orderBy('branch_id')
            ->first();

        if ($setting === null || $setting->branch === null) {
            return null;
        }

        $html = DailySummaryMessage::build($setting->branch, $this->to, $this->tenant->locale ?? 'km');

        return [
            'text' => html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
            'sent' => $setting->last_summary_for?->toDateString() === $this->to,
            'time' => substr((string) $setting->daily_summary_time, 0, 5),
        ];
    }

    /** Percent change, or null when there is nothing to compare with. */
    public static function change(int $now, int $before): ?int
    {
        if ($before === 0) {
            return null;
        }

        return (int) round(($now - $before) * 100 / abs($before));
    }

    /** Change in tenths of a percent (8.4% → 84), or null. */
    public static function changeTenths(int $now, int $before): ?int
    {
        if ($before === 0) {
            return null;
        }

        return (int) round(($now - $before) * 1000 / abs($before));
    }

    /**
     * @param  array<string, int>  $amounts
     * @return list<array{key: string, amount: int, share: int}>
     */
    private function shares(array $amounts): array
    {
        $total = array_sum($amounts);
        $rows = [];

        foreach ($amounts as $key => $amount) {
            $rows[] = ['key' => (string) $key, 'amount' => $amount, 'share' => $total === 0 ? 0 : (int) round($amount * 100 / $total)];
        }

        return $rows;
    }

    /** @return array<int, int> hour => net sales */
    private function hourly(string $date): array
    {
        return $this->sales($date, $date)->toBase()
            ->whereNotNull('paid_at')
            ->selectRaw("extract(hour from (paid_at at time zone 'UTC') at time zone ?)::int as h, coalesce(sum(total_usd_cents - refunded_usd_cents), 0) as amount", [$this->tenant->timezone])
            ->groupByRaw('1')
            ->pluck('amount', 'h')
            ->map(fn (mixed $v): int => (int) $v)
            ->all();
    }

    /** @return array<string, int> date => net sales */
    private function daily(string $from, string $to): array
    {
        return $this->sales($from, $to)->toBase()
            ->selectRaw('business_date::date as d, coalesce(sum(total_usd_cents - refunded_usd_cents), 0) as amount')
            ->groupByRaw('1')->orderByRaw('1')
            ->get()
            ->mapWithKeys(fn (object $row): array => [substr((string) $row->d, 0, 10) => (int) $row->amount])
            ->all();
    }

    private function items(string $from, string $to): \Illuminate\Database\Query\Builder
    {
        return OrderItem::query()->toBase()
            ->whereIn('order_items.order_id', $this->sales($from, $to)->select('orders.id'))
            ->selectRaw(
                "order_items.product_id, max(order_items.name->>'en') as name_en, max(order_items.name->>'km') as name_km,
                 sum(order_items.qty) as qty, sum(order_items.total_usd_cents) as sales"
            )
            ->groupBy('order_items.product_id')
            ->orderByDesc('sales');
    }

    /** @return Builder<Order> */
    private function sales(string $from, string $to): Builder
    {
        return Order::query()
            ->whereBetween('orders.business_date', [$from, $to])
            ->whereIn('orders.status', [OrderStatus::Paid->value, OrderStatus::Refunded->value])
            ->when($this->branchId !== null, fn (Builder $q) => $q->where('orders.branch_id', $this->branchId));
    }

    /** @return Builder<Device> */
    private function activeDevices(): Builder
    {
        return Device::query()
            ->whereNotNull('paired_at')
            ->whereNull('revoked_at')
            ->when($this->branchId !== null, fn (Builder $q) => $q->where('branch_id', $this->branchId));
    }
}
