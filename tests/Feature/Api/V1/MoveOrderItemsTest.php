<?php

declare(strict_types=1);

use App\Enums\Module;
use App\Models\AuditLog;
use App\Models\DiningTable;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->world = world(['modules' => [Module::Core->value, Module::Restaurant->value]]);
    $this->menu = menu($this->world);
    $this->headers = deviceHeaders($this->world->device, $this->world->cashier);

    [$this->t1, $this->t2] = asTenant($this->world->tenant, fn () => [
        DiningTable::factory()->create(['branch_id' => $this->world->branch->id, 'name' => 'T1']),
        DiningTable::factory()->create(['branch_id' => $this->world->branch->id, 'name' => 'T2']),
    ]);

    // T1: latte $3.50 (sent) + croissant $2.00; T2: croissant $2.00.
    $this->latte = line($this->menu->latte);
    $this->croissant = line($this->menu->croissant);
    $this->a = orderPayload([$this->latte, $this->croissant], ['type' => 'dine_in', 'table_id' => $this->t1->id, 'send_to_kitchen' => true]);
    $this->b = orderPayload([line($this->menu->croissant)], ['type' => 'dine_in', 'table_id' => $this->t2->id]);
    $this->postJson('/api/v1/orders', $this->a, $this->headers)->assertCreated();
    $this->postJson('/api/v1/orders', $this->b, $this->headers)->assertCreated();
});

it('splits a bill by item into a new order on the same table', function () {
    $newId = (string) Str::uuid();

    $this->postJson("/api/v1/orders/{$this->a['id']}/move-items", ['item_ids' => [$this->croissant['id']], 'new_order_id' => $newId], $this->headers)
        ->assertOk()
        ->assertJsonPath('data.total_usd_cents', 350)
        ->assertJsonCount(1, 'data.items')
        ->assertJsonPath('target.id', $newId)
        ->assertJsonPath('target.table_id', $this->t1->id)
        ->assertJsonPath('target.total_usd_cents', 200)
        ->assertJsonPath('target.total_khr', 8000)
        ->assertJsonPath('target.items.0.id', $this->croissant['id'])
        ->assertJsonPath('target.items.0.kitchen_status', 'sent');

    // Retried after a lost response: same result, nothing moves twice.
    $this->postJson("/api/v1/orders/{$this->a['id']}/move-items", ['item_ids' => [$this->croissant['id']], 'new_order_id' => $newId], $this->headers)
        ->assertOk()
        ->assertJsonPath('data.total_usd_cents', 350)
        ->assertJsonPath('target.total_usd_cents', 200);
});

it('merges a table into another and closes the emptied order', function () {
    $this->postJson("/api/v1/orders/{$this->b['id']}/move-items", [
        'item_ids' => [$this->b['items'][0]['id']],
        'target_order_id' => $this->a['id'],
    ], $this->headers)
        ->assertOk()
        ->assertJsonPath('data.status', 'voided')
        ->assertJsonPath('data.total_usd_cents', 0)
        ->assertJsonPath('target.total_usd_cents', 750)
        ->assertJsonCount(3, 'target.items')
        ->assertJsonPath('target.items.2.line_no', 3);

    // Retried after a lost response: the same answer.
    $this->postJson("/api/v1/orders/{$this->b['id']}/move-items", ['item_ids' => [$this->b['items'][0]['id']], 'target_order_id' => $this->a['id']], $this->headers)
        ->assertOk()->assertJsonPath('target.total_usd_cents', 750);

    $this->getJson('/api/v1/tables', deviceHeaders($this->world->device))
        ->assertJsonCount(1, 'data.0.open_orders')
        ->assertJsonCount(0, 'data.1.open_orders');

    $log = asTenant($this->world->tenant, fn () => AuditLog::query()->where('action', 'order.items_moved')->sole());
    expect($log->subject_id)->toBe($this->b['id']);
});

it('refuses paid, discounted and foreign items', function () {
    $this->postJson("/api/v1/orders/{$this->a['id']}/move-items", ['item_ids' => [(string) Str::uuid()], 'target_order_id' => $this->b['id']], $this->headers)
        ->assertStatus(422)->assertJsonPath('code', 'VALIDATION_FAILED');

    $this->postJson("/api/v1/orders/{$this->b['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => 100], $this->headers)->assertCreated();
    $this->postJson("/api/v1/orders/{$this->a['id']}/move-items", ['item_ids' => [$this->croissant['id']], 'target_order_id' => $this->b['id']], $this->headers)
        ->assertStatus(409)->assertJsonPath('code', 'ORDER_HAS_PAYMENTS');

    $discounted = orderPayload([line($this->menu->croissant)], ['type' => 'dine_in', 'table_id' => $this->t2->id, 'discount' => ['type' => 'percent', 'value' => 500]]);
    $this->postJson('/api/v1/orders', $discounted, $this->headers)->assertCreated();
    $this->postJson("/api/v1/orders/{$discounted['id']}/move-items", ['item_ids' => [$discounted['items'][0]['id']], 'new_order_id' => (string) Str::uuid()], $this->headers)
        ->assertStatus(409)->assertJsonPath('code', 'ORDER_HAS_DISCOUNT');
});

it('refuses a stale version', function () {
    $this->postJson("/api/v1/orders/{$this->a['id']}/move-items", ['item_ids' => [$this->croissant['id']], 'new_order_id' => (string) Str::uuid(), 'version' => 99], $this->headers)
        ->assertStatus(409)->assertJsonPath('code', 'ORDER_VERSION_CONFLICT');
});
