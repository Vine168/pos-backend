<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\BranchProduct;
use App\Models\ExchangeRate;
use App\Models\Order;
use App\Models\Product;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->world = world();
    $this->menu = menu($this->world);
    $this->headers = deviceHeaders($this->world->device, $this->world->cashier);
});

it('creates an order with server-side prices and totals', function () {
    $payload = orderPayload([
        line($this->menu->latte, 2, ['variant_id' => $this->menu->large->id, 'modifier_ids' => [$this->menu->pearl->id]]),
        line($this->menu->croissant),
    ]);

    $this->postJson('/api/v1/orders', $payload, $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.id', $payload['id'])
        ->assertJsonPath('data.number', 1)
        ->assertJsonPath('data.display_number', '#001')
        ->assertJsonPath('data.status', 'open')
        ->assertJsonPath('data.version', 1)
        // (350 + 50 + 25) × 2 + 200
        ->assertJsonPath('data.subtotal_usd_cents', 1050)
        ->assertJsonPath('data.total_usd_cents', 1050)
        ->assertJsonPath('data.total_khr', 42000)
        ->assertJsonPath('data.due_khr', 42000)
        ->assertJsonPath('data.exchange_rate', 4000)
        ->assertJsonPath('data.items.0.name.en', 'Iced latte')
        ->assertJsonPath('data.items.0.variant_name.en', 'Large')
        ->assertJsonPath('data.items.0.unit_price_usd_cents', 400)
        ->assertJsonPath('data.items.0.modifiers_usd_cents', 25)
        ->assertJsonPath('data.items.0.total_usd_cents', 850)
        ->assertJsonPath('data.items.0.modifiers.0.price_usd_cents', 25)
        ->assertJsonPath('data.items.1.total_usd_cents', 200)
        ->assertJsonPath('data.staff_id', $this->world->cashier->id);
});

it('is idempotent: sending the same order again does not create another', function () {
    $payload = orderPayload([line($this->menu->croissant)]);

    $this->postJson('/api/v1/orders', $payload, $this->headers)->assertCreated();
    $this->postJson('/api/v1/orders', $payload, $this->headers)->assertOk()->assertJsonPath('data.number', 1);

    expect(asTenant($this->world->tenant, fn () => Order::query()->count()))->toBe(1);
});

it('replaces the lines of an open order and bumps its version', function () {
    $keep = line($this->menu->latte);
    $payload = orderPayload([$keep, line($this->menu->croissant)]);
    $this->postJson('/api/v1/orders', $payload, $this->headers)->assertCreated();

    $payload['items'] = [array_merge($keep, ['qty' => 3])];
    $payload['version'] = 1;

    $this->postJson('/api/v1/orders', $payload, $this->headers)
        ->assertOk()
        ->assertJsonPath('data.version', 2)
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('data.total_usd_cents', 1050);

    // A device that still has version 1 is told to reload.
    $this->postJson('/api/v1/orders', $payload, $this->headers)
        ->assertStatus(409)->assertJsonPath('code', 'ORDER_VERSION_CONFLICT');
});

it('keeps the price of lines already on the order when the menu price changes', function () {
    $keep = line($this->menu->latte);
    $payload = orderPayload([$keep]);
    $this->postJson('/api/v1/orders', $payload, $this->headers)->assertCreated();

    asTenant($this->world->tenant, fn () => $this->menu->latte->update(['price_usd_cents' => 500]));

    $payload['items'][] = line($this->menu->latte);
    $this->postJson('/api/v1/orders', $payload, $this->headers)
        ->assertOk()
        ->assertJsonPath('data.items.0.unit_price_usd_cents', 350)
        ->assertJsonPath('data.items.1.unit_price_usd_cents', 500)
        ->assertJsonPath('data.total_usd_cents', 850);
});

it('numbers orders per branch and business day', function () {
    $this->travelTo(now()->setTimezone('Asia/Phnom_Penh')->setTime(10, 0)->utc());

    foreach ([1, 2] as $n) {
        $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant)]), $this->headers)->assertJsonPath('data.number', $n);
    }

    // 02:00 the next morning is still the same business day (cutoff 04:00).
    // (Staff sessions end after 12 idle hours, so sign in again after each jump.)
    $this->travelTo(now()->setTimezone('Asia/Phnom_Penh')->addDay()->setTime(2, 0)->utc());
    $this->headers = deviceHeaders($this->world->device, $this->world->cashier);
    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant)]), $this->headers)->assertJsonPath('data.number', 3);

    $this->travelTo(now()->setTimezone('Asia/Phnom_Penh')->setTime(5, 0)->utc());
    $this->headers = deviceHeaders($this->world->device, $this->world->cashier);
    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant)]), $this->headers)->assertJsonPath('data.number', 1);
});

it('applies service charge and exclusive tax from the tenant settings', function () {
    asTenant($this->world->tenant, fn () => $this->world->tenant->update(['service_charge_bp' => 500, 'tax_rate_bp' => 1000, 'tax_inclusive' => false]));

    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant, 5)]), $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.subtotal_usd_cents', 1000)
        ->assertJsonPath('data.service_usd_cents', 50)
        ->assertJsonPath('data.tax_usd_cents', 105)
        ->assertJsonPath('data.total_usd_cents', 1155)
        ->assertJsonPath('data.total_khr', 46200);
});

it('snapshots the exchange rate when the order is opened', function () {
    $payload = orderPayload([line($this->menu->croissant)]);
    $this->postJson('/api/v1/orders', $payload, $this->headers)->assertJsonPath('data.exchange_rate', 4000);

    asTenant($this->world->tenant, fn () => ExchangeRate::factory()->create(['usd_to_khr' => 4100, 'effective_from' => now()->addSecond()]));
    $this->travel(5)->seconds();

    $payload['items'][] = line($this->menu->croissant);
    $this->postJson('/api/v1/orders', $payload, $this->headers)
        ->assertJsonPath('data.exchange_rate', 4000)
        ->assertJsonPath('data.total_khr', 16000);

    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant)]), $this->headers)
        ->assertJsonPath('data.exchange_rate', 4100)
        ->assertJsonPath('data.total_khr', 8200);
});

it('refuses a client price that differs from the catalog', function () {
    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->latte, 1, ['unit_price_usd_cents' => 100])]), $this->headers)
        ->assertStatus(422)
        ->assertJsonPath('code', 'PRICE_MISMATCH')
        ->assertJsonValidationErrors(['items.0.unit_price_usd_cents']);

    // Matching the catalog is fine.
    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->latte, 1, ['unit_price_usd_cents' => 350])]), $this->headers)
        ->assertCreated();
});

it('needs a manager to override a price, and audits it', function () {
    $override = fn () => orderPayload([line($this->menu->latte, 1, ['unit_price_usd_cents' => 300, 'price_override' => true])]);

    $this->postJson('/api/v1/orders', $override(), $this->headers)
        ->assertStatus(403)->assertJsonPath('code', 'MANAGER_APPROVAL_REQUIRED');

    $this->postJson('/api/v1/orders', $override() + ['approval' => ['staff_id' => $this->world->manager->id, 'pin' => '0000']], $this->headers)
        ->assertStatus(422)->assertJsonPath('code', 'MANAGER_APPROVAL_INVALID');

    // A cashier cannot approve.
    $this->postJson('/api/v1/orders', $override() + ['approval' => ['staff_id' => $this->world->cashier->id, 'pin' => '1234']], $this->headers)
        ->assertJsonPath('code', 'MANAGER_APPROVAL_INVALID');

    $this->postJson('/api/v1/orders', $override() + ['approval' => ['staff_id' => $this->world->manager->id, 'pin' => '9999']], $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.items.0.unit_price_usd_cents', 300)
        ->assertJsonPath('data.items.0.catalog_unit_price_usd_cents', 350)
        ->assertJsonPath('data.items.0.price_overridden', true)
        ->assertJsonPath('data.total_usd_cents', 300);

    $log = asTenant($this->world->tenant, fn () => AuditLog::query()->where('action', 'order.price_overridden')->sole());
    expect($log->approved_by_staff_id)->toBe($this->world->manager->id)
        ->and($log->data['unit_price_usd_cents'])->toBe(300);
});

it('counts wrong manager PINs towards the manager lockout', function () {
    $payload = orderPayload([line($this->menu->latte, 1, ['unit_price_usd_cents' => 300, 'price_override' => true])]);

    for ($i = 0; $i < 4; $i++) {
        $this->postJson('/api/v1/orders', $payload + ['approval' => ['staff_id' => $this->world->manager->id, 'pin' => '0000']], $this->headers)
            ->assertJsonPath('code', 'MANAGER_APPROVAL_INVALID');
    }

    $this->postJson('/api/v1/orders', $payload + ['approval' => ['staff_id' => $this->world->manager->id, 'pin' => '0000']], $this->headers)
        ->assertStatus(423)->assertJsonPath('code', 'STAFF_LOCKED');
    $this->postJson('/api/v1/orders', $payload + ['approval' => ['staff_id' => $this->world->manager->id, 'pin' => '9999']], $this->headers)
        ->assertStatus(423);
});

it('lets a signed-in manager override prices without a second PIN', function () {
    $headers = deviceHeaders($this->world->device, $this->world->manager);

    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->latte, 1, ['unit_price_usd_cents' => 0, 'price_override' => true])]), $headers)
        ->assertCreated()->assertJsonPath('data.total_usd_cents', 0);
});

it('lets a cashier give discounts up to the limit; more needs a manager', function () {
    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant, 5)], ['discount' => ['type' => 'percent', 'value' => 1000, 'reason' => 'regular']]), $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.discount_usd_cents', 100)
        ->assertJsonPath('data.total_usd_cents', 900)
        ->assertJsonPath('data.discount.approved_by', null);

    $big = orderPayload([line($this->menu->croissant, 5)], ['discount' => ['type' => 'amount', 'value' => 500]]);
    $this->postJson('/api/v1/orders', $big, $this->headers)
        ->assertStatus(403)->assertJsonPath('code', 'MANAGER_APPROVAL_REQUIRED');

    $this->postJson('/api/v1/orders', $big + ['approval' => ['staff_id' => $this->world->manager->id, 'pin' => '9999']], $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.total_usd_cents', 500)
        ->assertJsonPath('data.discount.approved_by', $this->world->manager->id);

    expect(asTenant($this->world->tenant, fn () => AuditLog::query()->where('action', 'order.discount_applied')->count()))->toBe(2);
});

it('re-asks for approval when lines are removed and a fixed discount goes over the limit', function () {
    $keep = line($this->menu->croissant);
    $payload = orderPayload([$keep, line($this->menu->croissant, 9)], ['discount' => ['type' => 'amount', 'value' => 100]]);
    $this->postJson('/api/v1/orders', $payload, $this->headers)->assertCreated();

    $payload['items'] = [$keep]; // $1 off $2 = 50%
    $this->postJson('/api/v1/orders', $payload, $this->headers)
        ->assertJsonPath('code', 'MANAGER_APPROVAL_REQUIRED');
});

it('refuses products that are inactive, not sold at the branch, or of another shop', function () {
    $other = world();
    $foreign = asTenant($other->tenant, fn () => Product::factory()->create());

    asTenant($this->world->tenant, function () {
        BranchProduct::query()->create(['branch_id' => $this->world->branch->id, 'product_id' => $this->menu->croissant->id, 'available' => false]);
        $this->menu->latte->update(['active' => false]);
    });

    foreach ([$this->menu->croissant, $this->menu->latte, $foreign] as $product) {
        $this->postJson('/api/v1/orders', orderPayload([line($product)]), $this->headers)
            ->assertStatus(422)->assertJsonPath('code', 'PRODUCT_UNAVAILABLE');
    }
});

it('uses the branch price', function () {
    asTenant($this->world->tenant, fn () => BranchProduct::query()->create([
        'branch_id' => $this->world->branch->id, 'product_id' => $this->menu->croissant->id, 'price_usd_cents_override' => 250,
    ]));

    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant)]), $this->headers)
        ->assertJsonPath('data.items.0.unit_price_usd_cents', 250)
        ->assertJsonPath('data.items.0.catalog_unit_price_usd_cents', 250);
});

it('validates options against the product modifier groups', function () {
    asTenant($this->world->tenant, fn () => $this->menu->toppings->update(['max_select' => 1]));

    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant, 1, ['modifier_ids' => [$this->menu->pearl->id]])]), $this->headers)
        ->assertStatus(422)->assertJsonPath('code', 'INVALID_MODIFIERS');

    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->latte, 1, ['modifier_ids' => [$this->menu->pearl->id, $this->menu->jelly->id]])]), $this->headers)
        ->assertJsonPath('code', 'INVALID_MODIFIERS');

    asTenant($this->world->tenant, fn () => $this->menu->toppings->update(['required' => true]));
    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->latte)]), $this->headers)
        ->assertJsonPath('code', 'INVALID_MODIFIERS');
});

it('sends to the kitchen', function () {
    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant)], ['send_to_kitchen' => true]), $this->headers)
        ->assertJsonPath('data.status', 'sent')
        ->assertJsonPath('data.items.0.kitchen_status', 'sent');
});

it('refuses an order id that belongs to another shop', function () {
    $other = world();
    $otherHeaders = deviceHeaders($other->device, $other->cashier);
    $otherMenu = menu($other);

    $payload = orderPayload([line($otherMenu->croissant)]);
    $this->postJson('/api/v1/orders', $payload, $otherHeaders)->assertCreated();

    $payload['items'] = [line($this->menu->croissant)];
    $this->postJson('/api/v1/orders', $payload, $this->headers)
        ->assertStatus(409)->assertJsonPath('code', 'ID_CONFLICT');
});

it('lists and shows orders of the branch only', function () {
    $mine = orderPayload([line($this->menu->croissant)]);
    $this->postJson('/api/v1/orders', $mine, $this->headers)->assertCreated();

    $otherBranchDevice = asTenant($this->world->tenant, fn () => App\Models\Device::factory()->create(['branch_id' => Branch::factory()->create()->id]));
    $theirs = orderPayload([line($this->menu->croissant)]);
    $this->postJson('/api/v1/orders', $theirs, deviceHeaders($otherBranchDevice, $this->world->manager))->assertCreated();

    $this->getJson('/api/v1/orders', $this->headers)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $mine['id']);

    $this->getJson("/api/v1/orders/{$mine['id']}", $this->headers)->assertOk();
    $this->getJson("/api/v1/orders/{$theirs['id']}", $this->headers)->assertNotFound();
    $this->getJson('/api/v1/orders/'.Str::uuid(), $this->headers)->assertNotFound();
    $this->getJson('/api/v1/orders/not-a-uuid', $this->headers)->assertNotFound();
});

it('requires a staff session', function () {
    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant)]), deviceHeaders($this->world->device))
        ->assertStatus(401)->assertJsonPath('code', 'STAFF_SESSION_REQUIRED');
});

it('validates the payload', function () {
    $this->postJson('/api/v1/orders', ['id' => 'nope', 'items' => [['qty' => 0]]], $this->headers)
        ->assertStatus(422)
        ->assertJsonValidationErrors(['id', 'items.0.id', 'items.0.product_id', 'items.0.qty']);
});

it('resolves an order in the url for a fresh request (tenant set before binding)', function () {
    $order = orderPayload([line($this->menu->croissant)]);
    $this->postJson('/api/v1/orders', $order, $this->headers)->assertCreated();

    // A real request starts with no shop chosen; the device middleware must run before {order} is looked up.
    app(App\Services\Tenancy\TenantContext::class)->forget();

    $this->getJson("/api/v1/orders/{$order['id']}", $this->headers)->assertOk()->assertJsonPath('data.id', $order['id']);
});

it('marks orders taken by a waiter, or on a waiter device, as waiter orders', function () {
    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant)]), $this->headers)
        ->assertCreated()->assertJsonPath('data.source', 'pos');

    asTenant($this->world->tenant, fn () => $this->world->device->update(['type' => 'waiter']));
    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant)]), $this->headers)
        ->assertCreated()->assertJsonPath('data.source', 'waiter');

    asTenant($this->world->tenant, fn () => $this->world->device->update(['type' => 'pos']));
    $waiter = asTenant($this->world->tenant, fn () => App\Models\Staff::factory()->create(['branch_id' => $this->world->branch->id, 'role' => 'waiter']));
    $this->postJson('/api/v1/orders', orderPayload([line($this->menu->croissant)]), deviceHeaders($this->world->device, $waiter))
        ->assertCreated()->assertJsonPath('data.source', 'waiter');
});
