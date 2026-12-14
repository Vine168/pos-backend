<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\CashMovement;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemModifier;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Models\Refund;
use App\Models\Shift;
use Illuminate\Support\Str;

/*
| Orders, payments, refunds and shifts of one shop are invisible to another,
| both through the models (tenant scope) and through the API.
*/

beforeEach(function () {
    $this->a = world(['name' => 'Shop A']);
    $this->b = world(['name' => 'Shop B']);
    $menu = menu($this->a);

    $this->aHeaders = deviceHeaders($this->a->device, $this->a->manager);
    $this->bHeaders = deviceHeaders($this->b->device, $this->b->manager);

    $this->shift = openShift($this->aHeaders, 1000, 0);
    $this->order = orderPayload([line($menu->latte, 1, ['modifier_ids' => [$menu->pearl->id]])]);
    $this->postJson('/api/v1/orders', $this->order, $this->aHeaders)->assertCreated();
    $this->postJson("/api/v1/orders/{$this->order['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'cash', 'tendered_usd_cents' => 500], $this->aHeaders)->assertCreated();
    $this->postJson("/api/v1/orders/{$this->order['id']}/refunds", ['id' => (string) Str::uuid(), 'amount_usd_cents' => 100, 'reason' => 'x'], $this->aHeaders)->assertCreated();
    $this->postJson("/api/v1/shifts/{$this->shift}/cash-movements", ['id' => (string) Str::uuid(), 'type' => 'in', 'amount_usd_cents' => 100, 'amount_khr' => 0, 'reason' => 'x'], $this->aHeaders)->assertCreated();
});

it('scopes every POS model to its tenant', function (string $model) {
    expect(asTenant($this->a->tenant, fn () => $model::query()->count()))->toBeGreaterThan(0)
        ->and(asTenant($this->b->tenant, fn () => $model::query()->count()))->toBe(0);
})->with([
    Order::class, OrderItem::class, OrderItemModifier::class, Payment::class, PaymentEvent::class,
    Refund::class, Shift::class, CashMovement::class, AuditLog::class,
]);

it('does not let another shop act on the orders or shifts', function () {
    $id = $this->order['id'];

    $this->postJson("/api/v1/orders/{$id}/void", ['reason' => 'x'], $this->bHeaders)->assertNotFound();
    $this->postJson("/api/v1/orders/{$id}/refunds", ['id' => (string) Str::uuid(), 'amount_usd_cents' => 1, 'reason' => 'x'], $this->bHeaders)->assertNotFound();
    $this->postJson("/api/v1/shifts/{$this->shift}/close", ['counted_cash_usd_cents' => 0, 'counted_cash_khr' => 0], $this->bHeaders)->assertNotFound();
    $this->getJson('/api/v1/orders', $this->bHeaders)->assertOk()->assertJsonCount(0, 'data');

    $this->postJson('/api/v1/sync', ['operations' => [
        ['op' => 'order.void', 'order_id' => $id, 'data' => ['reason' => 'x']],
        ['op' => 'shift.close', 'shift_id' => $this->shift, 'data' => ['counted_cash_usd_cents' => 0, 'counted_cash_khr' => 0]],
    ]], $this->bHeaders)
        ->assertJsonPath('results.0.status', 404)
        ->assertJsonPath('results.1.status', 404);
});

it('does not accept a manager of another shop as approver', function () {
    $bCashier = deviceHeaders($this->b->device, $this->b->cashier);
    $menu = menu($this->b);

    $this->postJson('/api/v1/orders', orderPayload([line($menu->latte, 1, ['unit_price_usd_cents' => 1, 'price_override' => true])], [
        'approval' => ['staff_id' => $this->a->manager->id, 'pin' => '9999'],
    ]), $bCashier)->assertStatus(422)->assertJsonPath('code', 'MANAGER_APPROVAL_INVALID');
});
