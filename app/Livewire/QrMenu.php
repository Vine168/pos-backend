<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Actions\Orders\LinePricer;
use App\Actions\Orders\PricedLine;
use App\Actions\QrMenu\CallTable;
use App\Actions\QrMenu\PlaceQrOrder;
use App\Data\Pos\OrderItemInput;
use App\Enums\KitchenStatus;
use App\Enums\Module;
use App\Enums\OrderStatus;
use App\Events\TableCalled;
use App\Exceptions\ApiException;
use App\Http\Controllers\ReceiptController;
use App\Models\Branch;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\QrCode;
use App\Services\Money\ExchangeRate as Rate;
use App\Services\Money\OrderCalculator;
use App\Services\Money\OrderTotals;
use App\Services\QrMenu\QrMenuCatalog;
use App\Services\QrMenu\QrOrdering;
use App\Services\Tenancy\TenantContext;
use App\Services\Time\OpeningHours;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The public QR menu (/m/{code}), QR-Journey 1–3, QR-Edge 1–2: landing and
 * language, menu, item options, checkout, order status; closed, sold out and
 * rejected states.
 *
 * Everything the customer sends is only a wish list (product, variant, options,
 * qty, notes): prices and totals always come from the server (LinePricer), and
 * the order is created open for staff to check. The tenant comes from the QR
 * code on every request (the code is locked, so it cannot be swapped).
 */
final class QrMenu extends Component
{
    /** Every language the menu can show; the shop picks which (QrOrdering languages). */
    public const array LOCALES = ['km', 'en', 'zh'];

    #[Locked]
    public string $code = '';

    #[Locked]
    public string $orderId = '';

    public string $locale = 'km';

    /** landing, menu, cart or order */
    public string $screen = 'menu';

    public string $search = '';

    public bool $langSheet = false;

    /** @var array<string, array{product_id: int, variant_id: int|null, modifier_ids: list<int>, qty: int, notes: string}> */
    public array $cart = [];

    public string $notes = '';

    public ?int $picking = null;

    /** The cart line being edited in the options sheet. */
    public ?string $editing = null;

    public ?int $pickVariant = null;

    /** @var list<int> */
    public array $pickModifiers = [];

    public int $pickQty = 1;

    public string $pickNotes = '';

    /** The placed order shown on the status screen (one of this phone's orders). */
    public ?string $viewing = null;

    public ?string $error = null;

    public ?string $flash = null;

    /** What happened when the table called staff or asked for the bill. */
    public ?string $called = null;

    /** QR-Edge-1 "… just sold out": the product taken out of the cart. */
    public ?string $soldOut = null;

    public ?int $soldOutCategory = null;

    private ?QrCode $qr = null;

    public function mount(string $code, ?string $lang = null): void
    {
        $this->code = $code;
        $qr = $this->qr();

        // BO-QR-Codes "Last scan" (at most one write a minute per code).
        // The back office preview (BO-QR-Settings) is not a customer scan.
        if (! request()->boolean('preview') && ($qr->last_scanned_at === null || $qr->last_scanned_at->lt(Date::now()->subMinute()))) {
            $qr->forceFill(['last_scanned_at' => Date::now()])->saveQuietly();
        }

        $locales = $this->locales();
        $saved = $lang ?? session('qr.locale');
        $shop = $qr->branch->tenant->locale;
        $this->locale = in_array($saved, $locales, true) ? $saved : (in_array($shop, $locales, true) ? $shop : 'km');
        // First scan: choose a language (QR-Journey-1 landing). The back office preview starts on the menu.
        $this->screen = $saved === null && ! request()->boolean('preview') ? 'landing' : 'menu';
        $this->orderId = (string) Str::uuid();
    }

    public function setLocale(string $locale): void
    {
        if (in_array($locale, $this->locales(), true)) {
            $this->locale = $locale;
            session(['qr.locale' => $locale]);
        }

        $this->langSheet = false;

        if ($this->screen === 'landing') {
            $this->screen = 'menu';
        }
    }

    /** Landing → menu (with the language shown, so it is remembered). */
    public function start(): void
    {
        $this->setLocale($this->locale);
        $this->screen = 'menu';
    }

    public function show(string $screen): void
    {
        if (in_array($screen, ['menu', 'cart'], true)) {
            $this->screen = $screen;
            $this->picking = null;
        }
    }

    public function pick(int $productId): void
    {
        $this->qr();
        $this->reset('pickVariant', 'pickModifiers', 'pickNotes', 'error', 'editing', 'flash');
        $this->pickQty = 1;
        $this->picking = $productId;

        // QR-Journey-1: a product with sizes starts on its first size; options marked as the default start chosen.
        $product = $this->pickedProduct();
        $this->pickVariant = $product['variants'][0]['id'] ?? null;

        foreach ($product['groups'] ?? [] as $group) {
            foreach ($group['modifiers'] as $modifier) {
                if ($modifier['default'] && ($group['max'] === 0 || count(array_intersect($this->pickModifiers, array_column($group['modifiers'], 'id'))) < $group['max'])) {
                    $this->pickModifiers[] = $modifier['id'];
                }
            }
        }
    }

    /** QR-Journey-2 "Edit": the line's choices back in the options sheet. */
    public function edit(string $key): void
    {
        if (! isset($this->cart[$key])) {
            return;
        }

        $line = $this->cart[$key];
        $this->pick($line['product_id']);
        $this->editing = $key;
        $this->pickVariant = $line['variant_id'];
        $this->pickModifiers = $line['modifier_ids'];
        $this->pickQty = $line['qty'];
        $this->pickNotes = $line['notes'];
    }

    public function closePick(): void
    {
        $this->picking = null;
        $this->editing = null;
    }

    /** $max is ignored: the group's own limits apply. */
    public function toggleModifier(int $modifierId, int $groupId, ?int $max = null): void
    {
        $group = $this->pickedGroup($groupId);

        if ($group === null || ! in_array($modifierId, array_column($group['modifiers'], 'id'), true)) {
            return;
        }

        $inGroup = array_column($group['modifiers'], 'id');
        $chosen = array_values(array_intersect($this->pickModifiers, $inGroup));

        if (in_array($modifierId, $this->pickModifiers, true)) {
            // A required single choice stays chosen until another is picked.
            if (! ($group['max'] === 1 && $group['min'] >= 1)) {
                $this->pickModifiers = array_values(array_diff($this->pickModifiers, [$modifierId]));
            }

            return;
        }

        if ($group['max'] === 1) {
            $this->pickModifiers = array_values(array_diff($this->pickModifiers, $inGroup));
        } elseif ($group['max'] > 0 && count($chosen) >= $group['max']) {
            return;
        }

        $this->pickModifiers[] = $modifierId;
    }

    public function stepPick(int $delta): void
    {
        $this->pickQty = max(1, min(PlaceQrOrder::MAX_QTY, $this->pickQty + $delta));
    }

    public function addToCart(): void
    {
        $qr = $this->qr();

        if ($this->picking === null) {
            return;
        }

        if (! QrOrdering::isTakingOrders($qr->branch)) {
            $this->error = __('qr.closed.cannot_order');

            return;
        }

        $line = [
            'product_id' => $this->picking,
            'variant_id' => $this->pickVariant,
            'modifier_ids' => array_values(array_map(intval(...), $this->pickModifiers)),
            'qty' => max(1, min(PlaceQrOrder::MAX_QTY, $this->pickQty)),
            'notes' => Str::limit(trim($this->pickNotes), 120, ''),
        ];

        try {
            app(LinePricer::class)->price($qr->branch_id, [$this->input($line)], qrMenu: true);
        } catch (ApiException $e) {
            $this->error = $e->userMessage();

            return;
        }

        if ($this->editing !== null && isset($this->cart[$this->editing])) {
            $this->cart[$this->editing] = $line;
        } elseif (count($this->cart) >= PlaceQrOrder::MAX_LINES) {
            $this->error = __('qr.cart_full');

            return;
        } else {
            $this->cart[(string) Str::uuid()] = $line;
        }

        $this->picking = null;
        $this->editing = null;
        $this->error = null;
        $this->soldOut = null;
    }

    public function changeQty(string $key, int $delta): void
    {
        if (! isset($this->cart[$key])) {
            return;
        }

        $qty = $this->cart[$key]['qty'] + $delta;

        if ($qty < 1) {
            unset($this->cart[$key]);
        } else {
            $this->cart[$key]['qty'] = min(PlaceQrOrder::MAX_QTY, $qty);
        }

        if ($this->cart === [] && $this->screen === 'cart') {
            $this->screen = 'menu';
        }
    }

    public function placeOrder(PlaceQrOrder $action): void
    {
        $qr = $this->qr();
        $this->error = null;

        if ($this->cart === []) {
            return;
        }

        try {
            $order = $action->handle(
                $qr,
                $this->orderId,
                array_values(array_map(fn (array $line): OrderItemInput => $this->input($line), $this->cart)),
                trim($this->notes) !== '' ? Str::limit(trim($this->notes), 255, '') : null,
                (string) request()->ip(),
            );
        } catch (ApiException $e) {
            $this->error = $e->userMessage();

            return;
        }

        $placed = array_slice(array_unique([$order->id, ...$this->placedIds()]), 0, 10);
        session([$this->sessionKey() => $placed]);

        $this->reset('cart', 'notes', 'soldOut', 'soldOutCategory');
        $this->orderId = (string) Str::uuid();
        $this->viewing = $order->id;
        $this->screen = 'order';
    }

    /** QR-Journey-3 "Call staff" (table codes). */
    public function callStaff(CallTable $call): void
    {
        $this->callTable($call, TableCalled::STAFF);
    }

    /** QR-Journey-3 "Request bill" (table codes). */
    public function requestBill(CallTable $call): void
    {
        $this->callTable($call, TableCalled::BILL);
    }

    private function callTable(CallTable $call, string $kind): void
    {
        try {
            $now = $call->handle($this->qr(), $kind, (string) request()->ip());
        } catch (InvalidArgumentException) {
            $this->called = __('qr.call.unavailable');

            return;
        }

        $this->called = __($now ? "qr.call.{$kind}_sent" : "qr.call.{$kind}_already");
    }

    public function showOrder(string $id): void
    {
        if (in_array($id, $this->placedIds(), true)) {
            $this->viewing = $id;
            $this->screen = 'order';
        }
    }

    public function render(): View
    {
        $qr = $this->qr();
        $branch = $qr->branch;
        $tenant = $branch->tenant;
        app()->setLocale($this->locale);
        $catalog = new QrMenuCatalog($branch, $this->locale);
        $categories = $catalog->categories();
        [$lines, $totals] = $this->pricedCart($qr, $categories);
        $settings = QrOrdering::settings($tenant);
        $placed = $this->placedOrders($qr);
        $current = $this->screen === 'order' ? collect($placed)->firstWhere('id', $this->viewing) : null;

        if ($this->screen === 'order' && $current === null) {
            $this->screen = 'menu';
        }

        $picked = $this->picking !== null ? $this->findProduct($categories, $this->picking) : null;

        return view('livewire.qr-menu', [
            'shop' => $tenant->name,
            'shopKm' => $tenant->name_km,
            'branch' => $branch->name,
            'logo' => $tenant->logo_path !== null ? Storage::disk('public')->url($tenant->logo_path) : null,
            'accent' => is_string($settings['accent']) ? QrOrdering::usableAccent($settings['accent']) : null,
            'isTable' => $qr->kind === QrCode::KIND_TABLE,
            'place' => $qr->diningTable->name ?? $qr->label,
            'locales' => $this->locales(),
            'open' => QrOrdering::isTakingOrders($branch),
            'hours' => $this->hours($branch),
            'categories' => $this->search !== '' ? $this->filter($categories, $this->search) : $categories,
            'hasMenu' => $categories !== [],
            'picked' => $picked,
            'pickTotal' => $picked !== null ? $this->pickTotal($picked) : 0,
            'pickReady' => $picked !== null && $this->pickReady($picked),
            'inCart' => $this->countsInCart(),
            'lines' => $lines,
            'totals' => $totals,
            'taxInclusive' => $tenant->tax_inclusive,
            'khr' => fn (int $cents): int => $catalog->khr($cents),
            'placed' => $placed,
            'current' => $current,
            'suggestions' => $this->soldOut !== null ? $this->suggestions($categories) : [],
        ]);
    }

    /** @return list<string> */
    private function locales(): array
    {
        return array_values(array_intersect(self::LOCALES, QrOrdering::settings($this->qr()->branch->tenant)['languages']));
    }

    /**
     * Opening state for the header and QR-Edge-2 "closed".
     *
     * @return array{until: string|null, opens: string|null, off: bool, week: list<array{days: string, hours: string, today: bool}>}
     */
    private function hours(Branch $branch): array
    {
        $local = CarbonImmutable::now()->setTimezone($branch->effectiveTimezone());
        $hours = $branch->hours();
        $today = $hours->on(OpeningHours::dayOf($local));
        $open = QrOrdering::isTakingOrders($branch);
        $next = $open ? null : $hours->nextOpening($local);
        $opens = null;

        if ($next !== null) {
            $opens = $next->isSameDay($local) ? $next->format('H:i') : $next->locale($this->locale)->isoFormat('ddd').' '.$next->format('H:i');
        }

        return [
            'until' => $open && $today !== null && $hours->isOpenAt($local) ? $today['close'] : null,
            'opens' => $opens,
            'off' => ! $branch->qr_ordering,
            'week' => $hours->isUnset() ? [] : $this->week($hours, $local),
        ];
    }

    /**
     * "Mon – Fri 06:30 – 21:30", days in a row with the same hours together; today first.
     *
     * @return list<array{days: string, hours: string, today: bool}>
     */
    private function week(OpeningHours $hours, CarbonInterface $local): array
    {
        $dayName = fn (int $i): string => $local->copy()->startOfWeek()->addDays($i)->locale($this->locale)->isoFormat('ddd');
        $todayIndex = $local->dayOfWeekIso - 1;
        $label = fn (string $day): string => $hours->label($day) !== null ? str_replace('–', ' – ', (string) $hours->label($day)) : __('qr.closed.closed_day');

        $rows = [['days' => __('qr.closed.today', ['day' => $dayName($todayIndex)]), 'hours' => $label(OpeningHours::DAYS[$todayIndex]), 'today' => true]];
        $start = null;

        foreach (OpeningHours::DAYS as $i => $day) {
            $start ??= $i;
            $nextDay = OpeningHours::DAYS[$i + 1] ?? null;

            if ($nextDay === null || $label($nextDay) !== $label($day)) {
                $rows[] = ['days' => $start === $i ? $dayName($i) : $dayName($start).' – '.$dayName($i), 'hours' => $label($day), 'today' => false];
                $start = null;
            }
        }

        return $rows;
    }

    /**
     * @param  list<array{id: int, name: string, products: list<array<string, mixed>>}>  $categories
     * @return list<array{id: int, name: string, products: list<array<string, mixed>>}>
     */
    private function filter(array $categories, string $search): array
    {
        $needle = Str::lower(trim($search));

        return array_values(array_filter(array_map(fn (array $c): array => [
            ...$c,
            'products' => array_values(array_filter($c['products'], fn (array $p): bool => Str::contains(Str::lower(implode(' ', [$p['name'], $p['alt_name'] ?? '', $p['description'] ?? ''])), $needle))),
        ], $categories), fn (array $c): bool => $c['products'] !== []));
    }

    /** @return array<int, int> product id → how many are in the cart */
    private function countsInCart(): array
    {
        $counts = [];

        foreach ($this->cart as $line) {
            $counts[$line['product_id']] = ($counts[$line['product_id']] ?? 0) + $line['qty'];
        }

        return $counts;
    }

    /** @param  array<string, mixed>  $product */
    private function pickTotal(array $product): int
    {
        $unit = $product['price_usd_cents'];

        foreach ($product['variants'] as $variant) {
            if ($variant['id'] === $this->pickVariant) {
                $unit = $variant['price_usd_cents'];
            }
        }

        foreach ($product['groups'] as $group) {
            foreach ($group['modifiers'] as $modifier) {
                if (in_array($modifier['id'], $this->pickModifiers, true)) {
                    $unit += $modifier['price_usd_cents'];
                }
            }
        }

        return $unit * $this->pickQty;
    }

    /**
     * Every required group has enough choices (the server checks again).
     *
     * @param  array<string, mixed>  $product
     */
    private function pickReady(array $product): bool
    {
        foreach ($product['groups'] as $group) {
            if (count(array_intersect($this->pickModifiers, array_column($group['modifiers'], 'id'))) < $group['min']) {
                return false;
            }
        }

        return ! $product['sold_out'];
    }

    /**
     * QR-Edge-1 "Try instead": two products of the sold-out one's category.
     *
     * @param  list<array{id: int, name: string, products: list<array<string, mixed>>}>  $categories
     * @return list<array<string, mixed>>
     */
    private function suggestions(array $categories): array
    {
        $category = collect($categories)->firstWhere('id', $this->soldOutCategory);

        return collect($category['products'] ?? [])
            ->reject(fn (array $p): bool => $p['sold_out'] || isset($this->countsInCart()[$p['id']]))
            ->take(2)->values()->all();
    }

    /**
     * The cart priced by the server. Lines that can no longer be ordered are
     * dropped, and the customer is told which (QR-Edge-1).
     *
     * @param  list<array{id: int, name: string, products: list<array<string, mixed>>}>  $categories
     * @return array{0: list<array{key: string, line: PricedLine, total_usd_cents: int}>, 1: OrderTotals|null}
     */
    private function pricedCart(QrCode $qr, array $categories): array
    {
        while ($this->cart !== []) {
            $keys = array_keys($this->cart);

            try {
                $priced = app(LinePricer::class)->price($qr->branch_id, array_map(fn (array $l): OrderItemInput => $this->input($l), array_values($this->cart)), qrMenu: true);
            } catch (ApiException $e) {
                $index = (int) Str::between((string) array_key_first($e->errors), 'items.', '.');
                $key = $keys[$index] ?? $keys[0];
                $product = $this->findProduct($categories, $this->cart[$key]['product_id']);
                unset($this->cart[$key]);

                if ($product !== null && $product['sold_out']) {
                    $this->soldOut = $product['name'];
                    $this->soldOutCategory = $product['category_id'];
                } else {
                    $this->error = __('qr.item_removed');
                }

                continue;
            }

            $tenant = $qr->branch->tenant;
            $totals = OrderCalculator::calculate(
                array_map(fn (PricedLine $line) => $line->toOrderLine(), $priced),
                null,
                $tenant->service_charge_bp,
                $tenant->tax_rate_bp,
                $tenant->tax_inclusive,
                Rate::of(LinePricer::rateAt(CarbonImmutable::now()->utc())),
                $tenant->khrRounding(),
            );
            $lineTotals = $totals->lineTotalsCents();

            $lines = [];

            foreach ($priced as $i => $line) {
                $lines[] = ['key' => $keys[$i], 'line' => $line, 'total_usd_cents' => $lineTotals[$i]];
            }

            return [$lines, $totals];
        }

        return [[], null];
    }

    /**
     * This phone's orders of the last 12 hours, newest first, as the status screen shows them.
     *
     * @return list<array<string, mixed>>
     */
    private function placedOrders(QrCode $qr): array
    {
        $ids = $this->placedIds();

        if ($ids === []) {
            return [];
        }

        $tz = $qr->branch->effectiveTimezone();
        $time = fn (?CarbonInterface $at): ?string => $at?->copy()->setTimezone($tz)->format('H:i');

        return Order::query()
            ->whereKey($ids)
            ->where('qr_code_id', $qr->id)
            ->where('opened_at', '>=', CarbonImmutable::now()->subHours(12))
            ->with(['items', 'payments'])
            ->orderByDesc('opened_at')
            ->get()
            ->map(function (Order $order) use ($qr, $time): array {
                $status = self::customerStatus($order);
                $isTable = $qr->kind === QrCode::KIND_TABLE;
                $reached = ['received' => 0, 'paid' => 0, 'sent' => 1, 'preparing' => 1, 'ready' => 2, 'served' => 3][$status] ?? 0;
                $lastKitchen = $order->items->max('kitchen_updated_at');
                $steps = [
                    ['label' => __('qr.order.received'), 'done' => true, 'time' => $time($order->opened_at)],
                    ['label' => __('qr.order.preparing'), 'done' => $reached >= 1, 'time' => $reached >= 1 ? $time($order->sent_at) : null],
                    $isTable
                        ? ['label' => __('qr.order.served'), 'done' => $reached >= 3, 'time' => $reached >= 3 ? $time($lastKitchen) : null]
                        : ['label' => __('qr.order.ready'), 'done' => $reached >= 2, 'time' => $reached >= 2 ? $time($lastKitchen) : null],
                ];

                return [
                    'id' => $order->id,
                    'number' => (string) $order->number,
                    'display' => $order->displayNumber(),
                    'status' => $status,
                    'paid' => in_array($order->status, [OrderStatus::Paid, OrderStatus::Refunded], true),
                    'method' => $order->payments->first()?->method?->label(),
                    'reason' => $order->void_reason,
                    'receipt' => in_array($order->status, [OrderStatus::Paid, OrderStatus::Refunded], true) ? ReceiptController::url($order, $this->locale) : null,
                    'at' => $time($order->opened_at),
                    'steps' => $steps,
                    'total_usd_cents' => $order->total_usd_cents,
                    'total_khr' => $order->total_khr,
                    'service_usd_cents' => $order->service_usd_cents,
                    'service_bp' => $order->service_charge_bp,
                    'tax_usd_cents' => $order->tax_inclusive ? 0 : $order->tax_usd_cents,
                    'items' => $order->items->map(fn (OrderItem $i): array => [
                        'qty' => $i->qty,
                        'name' => $i->translate('name', $this->locale),
                        'total_usd_cents' => $i->total_usd_cents,
                    ])->values()->all(),
                ];
            })->values()->all();
    }

    /** What the customer sees: waiting for staff, in the kitchen, ready, served, paid, cancelled. */
    public static function customerStatus(Order $order): string
    {
        $kitchen = $order->items->map(fn (OrderItem $i): KitchenStatus => $i->kitchen_status);
        $all = fn (KitchenStatus $s): bool => $kitchen->isNotEmpty() && $kitchen->every(fn (KitchenStatus $k): bool => $k === $s);
        $any = fn (KitchenStatus $s): bool => $kitchen->contains($s);

        return match (true) {
            $order->status === OrderStatus::Voided => 'cancelled',
            $all(KitchenStatus::Served) => 'served',
            $any(KitchenStatus::Ready) => 'ready',
            $any(KitchenStatus::Preparing) => 'preparing',
            $any(KitchenStatus::Sent) => 'sent',
            in_array($order->status, [OrderStatus::Paid, OrderStatus::Refunded], true) => 'paid',
            default => 'received',
        };
    }

    /** @param array{product_id: int, variant_id: int|null, modifier_ids: list<int>, qty: int, notes: string} $line */
    private function input(array $line): OrderItemInput
    {
        return new OrderItemInput(
            id: (string) Str::uuid(),
            productId: (int) $line['product_id'],
            variantId: $line['variant_id'] !== null ? (int) $line['variant_id'] : null,
            qty: max(1, min(PlaceQrOrder::MAX_QTY, (int) $line['qty'])),
            unitPriceUsdCents: null,
            priceOverride: false,
            modifierIds: $line['modifier_ids'],
            notes: $line['notes'] !== '' ? $line['notes'] : null,
        );
    }

    /**
     * @param  list<array{id: int, name: string, products: list<array<string, mixed>>}>  $categories
     * @return array<string, mixed>|null
     */
    private function findProduct(array $categories, int $productId): ?array
    {
        foreach ($categories as $category) {
            foreach ($category['products'] as $product) {
                if ($product['id'] === $productId) {
                    return $product;
                }
            }
        }

        return null;
    }

    /** @return array<string, mixed>|null */
    private function pickedProduct(): ?array
    {
        $qr = $this->qr();

        return $this->picking !== null ? $this->findProduct((new QrMenuCatalog($qr->branch, $this->locale))->categories(), $this->picking) : null;
    }

    /** @return array<string, mixed>|null */
    private function pickedGroup(int $groupId): ?array
    {
        foreach ($this->pickedProduct()['groups'] ?? [] as $group) {
            if ($group['id'] === $groupId) {
                return $group;
            }
        }

        return null;
    }

    /** @return list<string> */
    private function placedIds(): array
    {
        $ids = session($this->sessionKey(), []);

        return is_array($ids) ? array_values(array_filter($ids, is_string(...))) : [];
    }

    private function sessionKey(): string
    {
        return 'qr.orders.'.$this->code;
    }

    /**
     * The QR code of this page, and its tenant set as the current tenant. 404 when
     * the code is unknown or off, the shop is suspended or has no QR menu.
     */
    private function qr(): QrCode
    {
        if ($this->qr !== null) {
            return $this->qr;
        }

        $tenancy = app(TenantContext::class);
        $qr = $tenancy->withoutTenancy(fn (): ?QrCode => QrCode::query()->with(['branch.tenant', 'diningTable'])->where('code', $this->code)->first());

        abort_if(! self::usable($qr), 404);

        $tenancy->set($qr->tenant_id);
        app()->setLocale(in_array($this->locale, self::LOCALES, true) ? $this->locale : 'km');

        return $this->qr = $qr;
    }

    /** @phpstan-assert-if-true QrCode $qr */
    public static function usable(?QrCode $qr): bool
    {
        return $qr !== null && $qr->active && $qr->branch->tenant->isActive() && $qr->branch->tenant->hasModule(Module::QrMenu);
    }
}
