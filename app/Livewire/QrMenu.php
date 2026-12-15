<?php

declare(strict_types=1);

namespace App\Livewire;

use App\Actions\Orders\LinePricer;
use App\Actions\Orders\PricedLine;
use App\Actions\QrMenu\PlaceQrOrder;
use App\Data\Pos\OrderItemInput;
use App\Enums\KitchenStatus;
use App\Enums\Module;
use App\Enums\OrderStatus;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\QrCode;
use App\Services\Money\ExchangeRate as Rate;
use App\Services\Money\OrderCalculator;
use App\Services\Money\OrderTotals;
use App\Services\QrMenu\QrMenuCatalog;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The public QR menu (/m/{code}): browse, build a cart, place an order.
 *
 * Everything the customer sends is only a wish list (product, variant, options,
 * qty, notes): prices and totals always come from the server (LinePricer), and
 * the order is created open for staff to check. The tenant comes from the QR
 * code on every request (the code is locked, so it cannot be swapped).
 */
final class QrMenu extends Component
{
    public const array LOCALES = ['km', 'en'];

    #[Locked]
    public string $code = '';

    #[Locked]
    public string $orderId = '';

    public string $locale = 'km';

    /** @var array<string, array{product_id: int, variant_id: int|null, modifier_ids: list<int>, qty: int, notes: string}> */
    public array $cart = [];

    public string $notes = '';

    public ?int $picking = null;

    public ?int $pickVariant = null;

    /** @var list<int> */
    public array $pickModifiers = [];

    public int $pickQty = 1;

    public string $pickNotes = '';

    public bool $showCart = false;

    public ?string $error = null;

    public ?string $flash = null;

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

        $saved = $lang ?? session('qr.locale');
        $this->locale = in_array($saved, self::LOCALES, true) ? $saved : (in_array($qr->branch->tenant->locale, self::LOCALES, true) ? $qr->branch->tenant->locale : 'km');
        $this->orderId = (string) Str::uuid();
    }

    public function setLocale(string $locale): void
    {
        if (in_array($locale, self::LOCALES, true)) {
            $this->locale = $locale;
            session(['qr.locale' => $locale]);
        }
    }

    public function pick(int $productId): void
    {
        $this->qr();
        $this->reset('pickVariant', 'pickModifiers', 'pickNotes', 'error');
        $this->pickQty = 1;
        $this->picking = $productId;
    }

    public function closePick(): void
    {
        $this->picking = null;
    }

    public function toggleModifier(int $modifierId, int $groupId, int $max): void
    {
        $catalogGroup = $this->pickedGroup($groupId);

        if ($catalogGroup === null || ! in_array($modifierId, array_column($catalogGroup['modifiers'], 'id'), true)) {
            return;
        }

        $inGroup = array_column($catalogGroup['modifiers'], 'id');

        if (in_array($modifierId, $this->pickModifiers, true)) {
            $this->pickModifiers = array_values(array_diff($this->pickModifiers, [$modifierId]));

            return;
        }

        if ($max === 1) {
            $this->pickModifiers = array_values(array_diff($this->pickModifiers, $inGroup));
        } elseif ($max > 0 && count(array_intersect($this->pickModifiers, $inGroup)) >= $max) {
            return;
        }

        $this->pickModifiers[] = $modifierId;
    }

    public function addToCart(): void
    {
        $qr = $this->qr();

        if ($this->picking === null) {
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

        if (count($this->cart) >= PlaceQrOrder::MAX_LINES) {
            $this->error = __('qr.cart_full');

            return;
        }

        $this->cart[(string) Str::uuid()] = $line;
        $this->picking = null;
        $this->error = null;
        $this->flash = __('qr.added');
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

        $this->reset('cart', 'notes', 'showCart');
        $this->orderId = (string) Str::uuid();
        $this->flash = __('qr.placed', ['number' => $order->displayNumber()]);
    }

    public function render(): View
    {
        $qr = $this->qr();
        app()->setLocale($this->locale);
        $catalog = new QrMenuCatalog($qr->branch, $this->locale);
        $categories = $catalog->categories();
        [$lines, $totals] = $this->pricedCart($qr);

        return view('livewire.qr-menu', [
            'shop' => $qr->branch->tenant->name,
            'branch' => $qr->branch->name,
            'table' => $qr->diningTable?->name,
            'categories' => $categories,
            'picked' => $this->picking !== null ? $this->findProduct($categories, $this->picking) : null,
            'lines' => $lines,
            'totals' => $totals,
            'khr' => fn (int $cents): int => $catalog->khr($cents),
            'placed' => $this->placedOrders($qr),
        ]);
    }

    /**
     * The cart priced by the server. Lines that can no longer be ordered are dropped.
     *
     * @return array{0: list<array{key: string, line: PricedLine, total_usd_cents: int}>, 1: OrderTotals|null}
     */
    private function pricedCart(QrCode $qr): array
    {
        while ($this->cart !== []) {
            $keys = array_keys($this->cart);

            try {
                $priced = app(LinePricer::class)->price($qr->branch_id, array_map(fn (array $l): OrderItemInput => $this->input($l), array_values($this->cart)), qrMenu: true);
            } catch (ApiException $e) {
                $index = (int) Str::between((string) array_key_first($e->errors), 'items.', '.');
                unset($this->cart[$keys[$index] ?? $keys[0]]);
                $this->error = __('qr.item_removed');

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
     * @return list<array{number: string, status: string, total_usd_cents: int, total_khr: int, items: list<string>}>
     */
    private function placedOrders(QrCode $qr): array
    {
        $ids = $this->placedIds();

        if ($ids === []) {
            return [];
        }

        return Order::query()
            ->whereKey($ids)
            ->where('qr_code_id', $qr->id)
            ->where('opened_at', '>=', CarbonImmutable::now()->subHours(12))
            ->with('items')
            ->orderByDesc('opened_at')
            ->get()
            ->map(fn (Order $order): array => [
                'number' => $order->displayNumber(),
                'status' => self::customerStatus($order),
                'total_usd_cents' => $order->total_usd_cents,
                'total_khr' => $order->total_khr,
                'items' => $order->items->map(fn (OrderItem $i): string => $i->qty.' × '.$i->translate('name', $this->locale))->values()->all(),
            ])->values()->all();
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
    private function pickedGroup(int $groupId): ?array
    {
        $qr = $this->qr();
        $product = $this->picking !== null ? $this->findProduct((new QrMenuCatalog($qr->branch, $this->locale))->categories(), $this->picking) : null;

        foreach ($product['groups'] ?? [] as $group) {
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
        $qr = $tenancy->withoutTenancy(fn (): ?QrCode => QrCode::query()->with('branch.tenant')->where('code', $this->code)->first());

        abort_if($qr === null || ! $qr->active || ! $qr->branch->tenant->isActive() || ! $qr->branch->tenant->hasModule(Module::QrMenu), 404);

        $tenancy->set($qr->tenant_id);
        app()->setLocale(in_array($this->locale, self::LOCALES, true) ? $this->locale : 'km');

        return $this->qr = $qr;
    }
}
