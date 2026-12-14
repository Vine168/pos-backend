<?php

declare(strict_types=1);

use App\Actions\Inventory\AdjustStock;
use App\Actions\Inventory\PurchaseOrders;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StockAdjustmentReason;
use App\Enums\StockItemMovementType;
use App\Enums\StockUnit;
use App\Filament\Office\Pages\StockAdjustments;
use App\Filament\Office\Resources\PurchaseOrders\Pages\CreatePurchaseOrder;
use App\Filament\Office\Resources\PurchaseOrders\Pages\ViewPurchaseOrder;
use App\Filament\Office\Resources\StockItems\Pages\ListStockItems;
use App\Filament\Office\Resources\Suppliers\Pages\ManageSuppliers;
use App\Models\Branch;
use App\Models\BranchProduct;
use App\Models\PurchaseOrder;
use App\Models\RecipeLine;
use App\Models\StockItem;
use App\Models\StockItemLevel;
use App\Models\StockItemMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Services\Stock\InventoryLedger;
use App\Services\Stock\InventoryStats;
use App\Services\Stock\PurchaseOrderMessage;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->world = world(['name' => 'Mlob Café']);
    $this->menu = menu($this->world);

    asTenant($this->world->tenant, function () {
        $this->dairy = Supplier::query()->create(['name' => 'Kampong Speu Dairy', 'payment_terms' => 'cash on delivery', 'lead_time_days' => 1, 'telegram' => 'ksdairy']);
        $this->milk = StockItem::query()->create(['name' => ['en' => 'Fresh milk', 'km' => 'ទឹកដោះគោស្រស់'], 'unit' => StockUnit::Ml, 'unit_cost_usd_cents' => 185, 'supplier_id' => $this->dairy->id, 'reorder_point' => 20_000]);
        $this->cups = StockItem::query()->create(['name' => ['en' => 'Cups 16 oz'], 'unit' => StockUnit::Pcs, 'unit_cost_usd_cents' => 10, 'reorder_point' => 300]);
        $this->ledger = app(InventoryLedger::class);
        $this->ledger->move($this->world->branch->id, $this->milk, 6_000, StockItemMovementType::Received);
        $this->ledger->move($this->world->branch->id, $this->cups, 420, StockItemMovementType::Received);
    });
});

function onHand(StockItem $item, int $branchId): int
{
    return (int) StockItemLevel::query()->where('stock_item_id', $item->id)->where('branch_id', $branchId)->value('qty');
}

function asOwner(object $test): User
{
    $owner = User::factory()->forTenant($test->world->tenant)->create(['name' => 'Sokha']);
    Filament::setCurrentPanel(Filament::getPanel('office'));
    $test->actingAs($owner);
    tenancy()->set($test->world->tenant->id);

    return $owner;
}

it('shows quantities in display units and costs per display unit', function () {
    expect(StockUnit::Ml->format(6_000))->toBe('6 L')
        ->and(StockUnit::Ml->format(1_250))->toBe('1.25 L')
        ->and(StockUnit::Ml->format(120))->toBe('120 ml')
        ->and(StockUnit::G->format(-400))->toBe("\u{2212}400 g")
        ->and(StockUnit::Ml->cost(500, 185))->toBe(93)
        ->and(StockUnit::Ml->toBase('1.5'))->toBe(1_500)
        ->and(StockUnit::Ml->displayQty(20_000))->toBe('20');
});

it('takes recipe items out of stock once when an order is paid', function () {
    asTenant($this->world->tenant, function () {
        // Every size: 200 ml milk and a cup; Large has its own recipe.
        RecipeLine::query()->create(['product_id' => $this->menu->latte->id, 'stock_item_id' => $this->milk->id, 'qty' => 200]);
        RecipeLine::query()->create(['product_id' => $this->menu->latte->id, 'stock_item_id' => $this->cups->id, 'qty' => 1]);
        RecipeLine::query()->create(['product_id' => $this->menu->latte->id, 'variant_id' => $this->menu->large->id, 'stock_item_id' => $this->milk->id, 'qty' => 300]);
    });
    $headers = deviceHeaders($this->world->device, $this->world->cashier);

    $order = $this->postJson('/api/v1/orders', orderPayload([
        line($this->menu->latte, 2), line($this->menu->latte, 1, ['variant_id' => $this->menu->large->id]), line($this->menu->croissant),
    ]), $headers)->assertCreated()->json('data');
    $this->postJson("/api/v1/orders/{$order['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => $order['total_usd_cents']], $headers)
        ->assertCreated()->assertJsonPath('order.status', 'paid');

    asTenant($this->world->tenant, function () use ($order) {
        // 6 L − 2 × 200 ml − 1 × 300 ml (Large uses only its own lines: no cup).
        expect(onHand($this->milk, $this->world->branch->id))->toBe(5_300)
            ->and(onHand($this->cups, $this->world->branch->id))->toBe(418);

        $sales = StockItemMovement::query()->where('type', StockItemMovementType::Sale)->where('order_id', $order['id'])->get();
        expect($sales)->toHaveCount(3)
            ->and($sales->sum('value_usd_cents'))->toBe(-(74 + 56 + 20))
            ->and($sales->pluck('staff_id')->unique()->all())->toBe([$this->world->cashier->id]);

        // The dashboard's gross margin uses what the recipes took out.
        $order = App\Models\Order::query()->findOrFail($order['id']);
        $kpis = (new App\Services\Reports\DashboardSummary($this->world->tenant, 'today', $order->business_date->toDateString()))->kpis();
        expect($kpis['margin'])->toBe(App\Services\Reports\DashboardSummary::margin($kpis['net'], 150))
            ->and($kpis['margin'])->toBeGreaterThan(0)
            ->and(App\Services\Reports\DashboardSummary::margin(1000, 300))->toBe(700)
            ->and(App\Services\Reports\DashboardSummary::margin(1000, 0))->toBeNull();

        // Running it again (a retried payment) takes nothing more.
        app(App\Actions\Stock\DeductStockForOrder::class)->handle($order);
        expect(onHand($this->milk, $this->world->branch->id))->toBe(5_300);
    });
});

it('saves waste, counts and moves between branches', function () {
    asTenant($this->world->tenant, function () {
        $other = Branch::factory()->create(['name' => 'BKK1']);
        $adjust = app(AdjustStock::class);

        $waste = $adjust->handle($this->world->branch->id, StockAdjustmentReason::Waste, [['stock_item_id' => $this->milk->id, 'qty' => 1_000]], null, 'Left out overnight');
        expect(onHand($this->milk, $this->world->branch->id))->toBe(5_000)
            ->and($waste->value_usd_cents)->toBe(-185);

        $count = $adjust->handle($this->world->branch->id, StockAdjustmentReason::Count, [['stock_item_id' => $this->cups->id, 'qty' => 408]], null);
        expect(onHand($this->cups, $this->world->branch->id))->toBe(408)
            ->and($count->value_usd_cents)->toBe(-120);

        $move = $adjust->handle($this->world->branch->id, StockAdjustmentReason::Transfer, [['stock_item_id' => $this->milk->id, 'qty' => 2_000]], null, null, $other->id);
        expect(onHand($this->milk, $this->world->branch->id))->toBe(3_000)
            ->and(onHand($this->milk, $other->id))->toBe(2_000)
            ->and($move->value_usd_cents)->toBe(0);

        expect(fn () => $adjust->handle($this->world->branch->id, StockAdjustmentReason::Transfer, [['stock_item_id' => $this->milk->id, 'qty' => 1]], null, null, $this->world->branch->id))
            ->toThrow(InvalidArgumentException::class);
    });
});

it('suggests, creates and receives a purchase order', function () {
    asTenant($this->world->tenant, function () {
        $orders = app(PurchaseOrders::class);

        // Milk is 6 L against 20 L: top up to 40 L → 34 L.
        $lines = $orders->suggest($this->world->branch->id, $this->dairy->id);
        expect($lines)->toBe([['stock_item_id' => $this->milk->id, 'qty' => 34_000, 'unit_cost_usd_cents' => 185]]);

        $po = $orders->create($this->world->branch->id, $this->dairy->id, $lines, null, Date::today()->addDay()->toDateString());
        $second = $orders->create($this->world->branch->id, $this->dairy->id, $lines, null);
        expect($po->reference())->toBe('PO-0001')
            ->and($second->reference())->toBe('PO-0002')
            ->and($po->total_usd_cents)->toBe(6_290)
            ->and(PurchaseOrderMessage::text($po))->toContain('Mlob Café · PO-0001')
            ->and(PurchaseOrderMessage::text($po))->toContain('Fresh milk 34 L')
            ->and(PurchaseOrderMessage::text($po))->toContain('pay cash on delivery');

        $orders->markSent($po);
        $line = $po->lines()->sole();
        $orders->receive($po, [$line->id => ['received_qty' => 30_000, 'unit_cost_usd_cents' => 190]], null);

        $po->refresh();
        expect($po->status)->toBe(PurchaseOrderStatus::Received)
            ->and($po->total_usd_cents)->toBe(5_700)
            ->and(onHand($this->milk, $this->world->branch->id))->toBe(36_000)
            ->and($this->milk->refresh()->unit_cost_usd_cents)->toBe(190);

        expect(fn () => $orders->receive($po, [], null))->toThrow(InvalidArgumentException::class);
        $orders->cancel($second);
        expect($second->refresh()->status)->toBe(PurchaseOrderStatus::Cancelled);
    });
});

it('works out low, expiring, value and how long stock lasts', function () {
    asTenant($this->world->tenant, function () {
        StockItemLevel::query()->where('stock_item_id', $this->cups->id)->update(['expires_on' => Date::today()->addDay()]);
        $this->ledger->move($this->world->branch->id, $this->milk, -2_800, StockItemMovementType::Sale);
        $stats = new InventoryStats($this->world->branch->id);

        expect($stats->low()->pluck('stock_item_id')->all())->toBe([$this->milk->id])
            ->and($stats->expiring()->pluck('stock_item_id')->all())->toBe([$this->cups->id])
            ->and($stats->value())->toBe(592 + 4_200)
            ->and($stats->lastsDays(3_200, $this->milk->id))->toBe(16.0);
    });
});

it('puts items sold out for the day back on sale', function () {
    asTenant($this->world->tenant, function () {
        BranchProduct::query()->forceCreate(['tenant_id' => $this->world->tenant->id, 'branch_id' => $this->world->branch->id, 'product_id' => $this->menu->latte->id, 'sold_out' => true, 'sold_out_until' => Date::now()->subMinute()]);
        BranchProduct::query()->forceCreate(['tenant_id' => $this->world->tenant->id, 'branch_id' => $this->world->branch->id, 'product_id' => $this->menu->croissant->id, 'sold_out' => true, 'sold_out_until' => Date::now()->addHour()]);
    });

    $this->artisan('pos:clear-sold-out')->assertSuccessful();

    asTenant($this->world->tenant, function () {
        expect(BranchProduct::query()->where('product_id', $this->menu->latte->id)->value('sold_out'))->toBeFalse()
            ->and(BranchProduct::query()->where('product_id', $this->menu->croissant->id)->value('sold_out'))->toBeTrue();
    });
});

it('lists the shop stock items with their status', function () {
    asOwner($this);
    $theirs = world();
    $theirItem = asTenant($theirs->tenant, fn () => StockItem::query()->create(['name' => ['en' => 'Their beans'], 'unit' => StockUnit::G]));

    Livewire::test(ListStockItems::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$this->milk, $this->cups])
        ->assertCanNotSeeTableRecords([$theirItem])
        ->assertSee('6 L')
        ->assertSee('Kampong Speu Dairy')
        ->assertSee(__('inventory.statuses.low'))
        ->assertSee(trans_choice('inventory.order_low', 1, ['n' => 1]))
        ->filterTable('attention')
        ->assertCanSeeTableRecords([$this->milk])
        ->assertCanNotSeeTableRecords([$this->cups]);
});

it('adds a stock item with its reorder point in display units', function () {
    asOwner($this);

    Livewire::test(ListStockItems::class)
        ->callAction('create', ['name' => ['en' => 'Tapioca pearls', 'km' => 'គុជ'], 'unit' => 'g', 'unit_cost_usd_cents' => '3.00', 'reorder_point' => '3', 'active' => true])
        ->assertHasNoActionErrors();

    $pearls = StockItem::query()->where('name->en', 'Tapioca pearls')->sole();
    expect($pearls->reorder_point)->toBe(3_000)->and($pearls->unit_cost_usd_cents)->toBe(300);
});

it('saves an adjustment from the page', function () {
    $owner = asOwner($this);

    Livewire::test(StockAdjustments::class)
        ->assertOk()
        ->call('setReason', 'waste')
        ->set('addItem', $this->milk->id)
        ->set('lines.0.qty', '2')
        ->assertSee('Write-off value: $3.70')
        ->set('note', 'Spilled')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('lines', []);

    expect(onHand($this->milk, $this->world->branch->id))->toBe(4_000);
    $movement = StockItemMovement::query()->where('type', StockItemMovementType::Waste)->sole();
    expect($movement->user_id)->toBe($owner->id);

    Livewire::test(StockAdjustments::class)->call('save')->assertHasErrors('lines');
});

it('creates a purchase order from the suggestions and receives it on the page', function () {
    asOwner($this);

    Livewire::withQueryParams(['supplier' => $this->dairy->id])
        ->test(CreatePurchaseOrder::class)
        ->assertSchemaStateSet(['supplier_id' => $this->dairy->id])
        ->call('create')
        ->assertHasNoFormErrors();

    $po = PurchaseOrder::query()->with('lines')->sole();
    expect($po->lines->sole()->qty)->toBe(34_000)
        ->and($po->status)->toBe(PurchaseOrderStatus::Draft);

    Livewire::test(ViewPurchaseOrder::class, ['record' => $po->getRouteKey()])
        ->assertOk()
        ->assertSee('PO-0001 · Kampong Speu Dairy')
        ->assertSee('Fresh milk 34 L')
        ->callAction('markSent')
        ->callAction('receive');

    expect($po->refresh()->status)->toBe(PurchaseOrderStatus::Received)
        ->and(onHand($this->milk, $this->world->branch->id))->toBe(40_000);
});

it('manages suppliers', function () {
    asOwner($this);

    Livewire::test(ManageSuppliers::class)
        ->assertOk()
        ->assertCanSeeTableRecords([$this->dairy])
        ->callAction('create', ['name' => 'Leaf & Co Supply', 'telegram' => '@leafco', 'lead_time_days' => 2, 'active' => true])
        ->assertHasNoActionErrors();

    expect(Supplier::query()->where('name', 'Leaf & Co Supply')->value('telegram'))->toBe('leafco');
});
