<?php

declare(strict_types=1);

use App\Enums\Module;
use App\Enums\StockMovementType;
use App\Exceptions\TenantMismatchException;
use App\Filament\Office\Resources\StockLevels\Pages\ManageStockLevels;
use App\Models\Payment;
use App\Models\Product;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\User;
use App\Services\Payments\Gateways\FakeGateway;
use App\Services\Stock\StockLedger;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->world = world(['modules' => [Module::Core->value, Module::Retail->value]]);
    $this->menu = menu($this->world);
    $this->headers = deviceHeaders($this->world->device, $this->world->cashier);
    $this->ledger = fn () => app(StockLedger::class);

    asTenant($this->world->tenant, function () {
        $this->menu->latte->update(['track_stock' => true]);
        app(StockLedger::class)->move($this->world->branch->id, $this->menu->latte->id, null, 10, StockMovementType::Receive);
        app(StockLedger::class)->move($this->world->branch->id, $this->menu->latte->id, $this->menu->large->id, 4, StockMovementType::Receive);
    });
});

function level(int $productId, ?int $variantId = null): int
{
    return StockLevel::query()->where('product_id', $productId)->when($variantId === null, fn ($q) => $q->whereNull('variant_id'), fn ($q) => $q->where('variant_id', $variantId))->value('qty');
}

/** Places and fully pays (card) an order: latte ×2, large latte ×1, croissant ×3. */
function paidOrder(array $headers, $menu): array
{
    $order = test()->postJson('/api/v1/orders', orderPayload([
        line($menu->latte, 2), line($menu->latte, 1, ['variant_id' => $menu->large->id]), line($menu->croissant, 3),
    ]), $headers)->assertCreated()->json('data');

    test()->postJson("/api/v1/orders/{$order['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => $order['total_usd_cents']], $headers)
        ->assertCreated()->assertJsonPath('order.status', 'paid');

    return $order;
}

it('takes tracked products out of stock when an order is paid', function () {
    $order = test()->postJson('/api/v1/orders', orderPayload([line($this->menu->latte, 2), line($this->menu->croissant)]), $this->headers)->json('data');

    // Part payment: nothing moves yet.
    $this->postJson("/api/v1/orders/{$order['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => 100], $this->headers)->assertCreated();
    expect(asTenant($this->world->tenant, fn () => level($this->menu->latte->id)))->toBe(10);

    $this->postJson("/api/v1/orders/{$order['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => $order['total_usd_cents'] - 100], $this->headers)->assertCreated();

    asTenant($this->world->tenant, function () use ($order) {
        expect(level($this->menu->latte->id))->toBe(8)
            ->and(StockLevel::query()->where('product_id', $this->menu->croissant->id)->exists())->toBeFalse();

        $sale = StockMovement::query()->where('type', 'sale')->sole();
        expect($sale->order_id)->toBe($order['id'])
            ->and($sale->order_item_id)->toBe($order['items'][0]['id'])
            ->and($sale->qty_change)->toBe(-2)
            ->and($sale->qty_after)->toBe(8)
            ->and($sale->staff_id)->toBe($this->world->cashier->id);
    });
});

it('keeps variants apart and may go below zero', function () {
    paidOrder($this->headers, $this->menu);
    paidOrder($this->headers, $this->menu);
    $order = paidOrder($this->headers, $this->menu);

    asTenant($this->world->tenant, function () {
        expect(level($this->menu->latte->id))->toBe(4)
            ->and(level($this->menu->latte->id, $this->menu->large->id))->toBe(1);
    });

    // Paying again (retry of a finished order) never takes stock twice.
    $this->postJson("/api/v1/orders/{$order['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => 1], $this->headers)->assertStatus(409);

    paidOrder($this->headers, $this->menu);
    paidOrder($this->headers, $this->menu);
    asTenant($this->world->tenant, fn () => expect(level($this->menu->latte->id))->toBe(0)->and(level($this->menu->latte->id, $this->menu->large->id))->toBe(-1));
});

it('takes stock once when a KHQR payment is confirmed', function () {
    Queue::fake();
    $order = $this->postJson('/api/v1/orders', orderPayload([line($this->menu->latte, 3)]), $this->headers)->json('data');
    $id = $this->postJson("/api/v1/orders/{$order['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'khqr', 'currency' => 'usd'], $this->headers)->assertCreated()->json('data.id');

    FakeGateway::settle(asTenant($this->world->tenant, fn () => Payment::query()->findOrFail($id)->provider_ref));
    $this->postJson("/api/v1/payments/{$id}/check", [], $this->headers)->assertOk();
    $this->postJson("/api/v1/payments/{$id}/check", [], $this->headers)->assertOk();

    asTenant($this->world->tenant, fn () => expect(level($this->menu->latte->id))->toBe(7)
        ->and(StockMovement::query()->where('type', 'sale')->count())->toBe(1));
});

it('leaves stock alone for shops without the retail module', function () {
    $this->world->tenant->update(['modules' => [Module::Core->value]]);
    paidOrder($this->headers, $this->menu);

    asTenant($this->world->tenant, fn () => expect(level($this->menu->latte->id))->toBe(10));
    $this->getJson('/api/v1/stock', deviceHeaders($this->world->device))->assertStatus(403)->assertJsonPath('code', 'MODULE_NOT_ENABLED');
    $this->getJson('/api/v1/bootstrap', deviceHeaders($this->world->device))->assertJsonCount(0, 'stock');
});

it('gives the POS the stock of its branch', function () {
    asTenant($this->world->tenant, fn () => StockLevel::query()->whereNull('variant_id')->update(['low_stock_threshold' => 10]));

    $this->getJson('/api/v1/stock', deviceHeaders($this->world->device))
        ->assertOk()
        ->assertJsonCount(2, 'data')
        ->assertJsonPath('data.0.product_id', $this->menu->latte->id)
        ->assertJsonPath('data.0.qty', 10)
        ->assertJsonPath('data.0.low', true);

    $this->getJson('/api/v1/bootstrap', deviceHeaders($this->world->device))->assertJsonCount(2, 'stock');

    $other = world(['modules' => [Module::Core->value, Module::Retail->value]]);
    $this->getJson('/api/v1/stock', deviceHeaders($other->device))->assertOk()->assertJsonCount(0, 'data');
});

it('never writes stock for another shop, and the ledger cannot be rewritten', function () {
    $foreign = asTenant(world()->tenant, fn () => Product::factory()->create(['track_stock' => true]));

    expect(fn () => asTenant($this->world->tenant, fn () => app(StockLedger::class)->move($this->world->branch->id, $foreign->id, null, 5, StockMovementType::Receive)))
        ->toThrow(TenantMismatchException::class);

    asTenant($this->world->tenant, function () {
        $movement = StockMovement::query()->first();
        expect($movement->update(['qty_change' => 999]))->toBeFalse()
            ->and($movement->delete())->toBeFalse();
    });
});

it('lets the office receive, count and adjust stock', function () {
    $owner = User::factory()->forTenant($this->world->tenant)->create();
    Filament::setCurrentPanel(Filament::getPanel('office'));
    $this->actingAs($owner);
    tenancy()->set($this->world->tenant->id);
    $level = StockLevel::query()->whereNull('variant_id')->sole();

    Livewire::test(ManageStockLevels::class)
        ->assertCanSeeTableRecords([$level])
        ->callAction('receive', ['branch_id' => $this->world->branch->id, 'product_id' => $this->menu->latte->id, 'qty' => 24, 'unit_cost_usd_cents' => '1.20', 'note' => 'PO 77'])
        ->assertHasNoActionErrors()
        ->callTableAction('level_count', $level, ['qty' => 30])
        ->assertHasNoTableActionErrors()
        ->callTableAction('level_adjust', $level, ['qty' => -2, 'note' => 'broken'])
        ->assertHasNoTableActionErrors()
        ->callTableAction('level_adjust', $level, ['qty' => 0, 'note' => 'nothing'])
        ->assertHasTableActionErrors(['qty']);

    expect($level->fresh()->qty)->toBe(28);

    $moves = StockMovement::query()->whereNull('variant_id')->orderBy('id')->get()->slice(1)->values();
    expect($moves->pluck('type')->map->value->all())->toBe(['receive', 'count', 'adjust'])
        ->and($moves->pluck('qty_change')->all())->toBe([24, -4, -2])
        ->and($moves[0]->unit_cost_usd_cents)->toBe(120)
        ->and($moves[0]->user_id)->toBe($owner->id);

    $this->world->tenant->update(['modules' => [Module::Core->value]]);
    $this->actingAs($owner->fresh());
    $this->get('/office/stock/stock-levels')->assertForbidden();
    $this->get('/office/stock/stock-movements')->assertForbidden();
});

it('lists low stock in the Telegram daily summary', function () {
    asTenant($this->world->tenant, function () {
        StockLevel::query()->whereNull('variant_id')->update(['low_stock_threshold' => 12]);
        $text = App\Services\Telegram\DailySummaryMessage::build($this->world->branch->fresh(), now()->toDateString(), 'en');

        expect($text)->toContain('Low stock:')->toContain('Iced latte: 10')->not->toContain('Large');
    });
});
