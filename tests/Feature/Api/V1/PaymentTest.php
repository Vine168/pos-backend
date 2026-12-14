<?php

declare(strict_types=1);

use App\Models\Branch;
use App\Models\Device;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->world = world();
    $this->menu = menu($this->world);
    $this->headers = deviceHeaders($this->world->device, $this->world->cashier);

    // A $3.50 order (៛14,000 at 4,000).
    $this->order = orderPayload([line($this->menu->latte)]);
    $this->postJson('/api/v1/orders', $this->order, $this->headers)->assertCreated();
});

function pay(string $orderId, array $body, array $headers): Illuminate\Testing\TestResponse
{
    return test()->postJson("/api/v1/orders/{$orderId}/payments", ['id' => (string) Str::uuid()] + $body, $headers);
}

it('needs an open shift for cash', function () {
    pay($this->order['id'], ['method' => 'cash', 'tendered_usd_cents' => 500], $this->headers)
        ->assertStatus(409)->assertJsonPath('code', 'SHIFT_NOT_OPEN');
});

it('takes dollars and gives change in riel, suggesting a dollar + riel mix', function () {
    openShift($this->headers);

    pay($this->order['id'], ['method' => 'cash', 'tendered_usd_cents' => 500], $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.amount_usd_cents', 350)
        ->assertJsonPath('data.change_usd_cents', 0)
        ->assertJsonPath('data.change_khr', 6000)
        ->assertJsonPath('data.mixed_change.usd_cents', 100)
        ->assertJsonPath('data.mixed_change.khr', 2000)
        ->assertJsonPath('order.status', 'paid')
        ->assertJsonPath('order.due_usd_cents', 0);
});

it('takes riel at the rounded riel price', function () {
    openShift($this->headers);

    pay($this->order['id'], ['method' => 'cash', 'tendered_khr' => 20000], $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.amount_khr', 14000)
        ->assertJsonPath('data.change_khr', 6000)
        ->assertJsonPath('data.mixed_change.usd_cents', 100)
        ->assertJsonPath('order.status', 'paid');

    // Change under one dollar: nothing to mix.
    $small = orderPayload([line($this->menu->latte)]);
    $this->postJson('/api/v1/orders', $small, $this->headers);
    pay($small['id'], ['method' => 'cash', 'tendered_khr' => 15000], $this->headers)
        ->assertJsonPath('data.change_khr', 1000)
        ->assertJsonPath('data.mixed_change', null);
});

it('takes dollars and riel together', function () {
    openShift($this->headers);

    pay($this->order['id'], ['method' => 'cash', 'tendered_usd_cents' => 200, 'tendered_khr' => 10000], $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.amount_usd_cents', 350)
        ->assertJsonPath('data.amount_khr', 6000)
        ->assertJsonPath('data.change_khr', 4000)
        ->assertJsonPath('order.status', 'paid');
});

it('gives part of the change in dollars when asked', function () {
    openShift($this->headers);

    pay($this->order['id'], ['method' => 'cash', 'tendered_usd_cents' => 1000, 'change_usd_cents' => 600], $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.change_usd_cents', 600)
        ->assertJsonPath('data.change_khr', 2000);

    $order2 = orderPayload([line($this->menu->latte)]);
    $this->postJson('/api/v1/orders', $order2, $this->headers);
    pay($order2['id'], ['method' => 'cash', 'tendered_usd_cents' => 500, 'change_usd_cents' => 200], $this->headers)
        ->assertStatus(422)->assertJsonValidationErrors(['change_usd_cents']);
});

it('records a partial payment and completes it with a second one', function () {
    openShift($this->headers);

    pay($this->order['id'], ['method' => 'cash', 'tendered_usd_cents' => 200], $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.amount_usd_cents', 200)
        ->assertJsonPath('order.status', 'open')
        ->assertJsonPath('order.due_usd_cents', 150)
        ->assertJsonPath('order.due_khr', 6000);

    // An order with payments cannot be changed any more.
    $this->postJson('/api/v1/orders', $this->order, $this->headers)
        ->assertStatus(409)->assertJsonPath('code', 'ORDER_NOT_EDITABLE');

    pay($this->order['id'], ['method' => 'card', 'amount_usd_cents' => 150, 'reference' => 'EDC-1'], $this->headers)
        ->assertCreated()
        ->assertJsonPath('order.status', 'paid')
        ->assertJsonCount(2, 'order.payments');
});

it('is idempotent: retrying a payment does not charge twice', function () {
    openShift($this->headers);
    $body = ['id' => (string) Str::uuid(), 'method' => 'cash', 'tendered_usd_cents' => 200];

    $this->postJson("/api/v1/orders/{$this->order['id']}/payments", $body, $this->headers)->assertCreated();
    $this->postJson("/api/v1/orders/{$this->order['id']}/payments", $body, $this->headers)
        ->assertOk()
        ->assertJsonPath('order.paid_usd_cents', 200);

    expect(asTenant($this->world->tenant, fn () => [Payment::query()->count(), PaymentEvent::query()->count()]))->toBe([1, 1]);
});

it('refuses to pay a paid order', function () {
    pay($this->order['id'], ['method' => 'card', 'amount_usd_cents' => 350], $this->headers)->assertCreated();

    pay($this->order['id'], ['method' => 'card', 'amount_usd_cents' => 350], $this->headers)
        ->assertStatus(409)->assertJsonPath('code', 'ORDER_ALREADY_PAID');

    // ...and returns closed orders unchanged when they are sent again.
    $this->postJson('/api/v1/orders', $this->order, $this->headers)->assertOk()->assertJsonPath('data.status', 'paid');
});

it('refuses card amounts over what is due, zero tender, and KHQR (no gateway yet)', function () {
    openShift($this->headers);

    pay($this->order['id'], ['method' => 'card', 'amount_usd_cents' => 351], $this->headers)->assertJsonPath('code', 'AMOUNT_EXCEEDS_DUE');
    pay($this->order['id'], ['method' => 'cash'], $this->headers)->assertJsonPath('code', 'INSUFFICIENT_TENDER');
    pay($this->order['id'], ['method' => 'khqr', 'amount_usd_cents' => 350], $this->headers)->assertJsonPath('code', 'PAYMENT_METHOD_NOT_SUPPORTED');
});

it('closes a free order with a zero payment', function () {
    $headers = deviceHeaders($this->world->device, $this->world->manager);
    $free = orderPayload([line($this->menu->croissant)], ['discount' => ['type' => 'percent', 'value' => 10000]]);
    $this->postJson('/api/v1/orders', $free, $headers)->assertCreated()->assertJsonPath('data.total_usd_cents', 0);
    openShift($headers);

    pay($free['id'], ['method' => 'cash'], $headers)->assertCreated()->assertJsonPath('order.status', 'paid');
});

it('shows a payment to devices of the same branch only', function () {
    $id = pay($this->order['id'], ['method' => 'card', 'amount_usd_cents' => 350], $this->headers)->json('data.id');

    $this->getJson("/api/v1/payments/{$id}", $this->headers)->assertOk()->assertJsonPath('data.method', 'card');

    $elsewhere = asTenant($this->world->tenant, fn () => Device::factory()->create(['branch_id' => Branch::factory()->create()->id]));
    $this->getJson("/api/v1/payments/{$id}", deviceHeaders($elsewhere, $this->world->manager))->assertNotFound();
    $this->postJson("/api/v1/orders/{$this->order['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => 1], deviceHeaders($elsewhere, $this->world->manager))
        ->assertNotFound();
});

it('hides orders and payments of other shops', function () {
    $other = world();
    $otherHeaders = deviceHeaders($other->device, $other->manager);
    $id = pay($this->order['id'], ['method' => 'card', 'amount_usd_cents' => 350], $this->headers)->json('data.id');

    $this->getJson("/api/v1/orders/{$this->order['id']}", $otherHeaders)->assertNotFound();
    $this->getJson("/api/v1/payments/{$id}", $otherHeaders)->assertNotFound();
    pay($this->order['id'], ['method' => 'card', 'amount_usd_cents' => 1], $otherHeaders)->assertNotFound();

    expect(asTenant($this->world->tenant, fn () => Order::query()->sole()->paid_usd_cents))->toBe(350);
});
