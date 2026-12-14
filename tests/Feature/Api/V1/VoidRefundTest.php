<?php

declare(strict_types=1);

use App\Models\AuditLog;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->world = world();
    $this->menu = menu($this->world);
    $this->headers = deviceHeaders($this->world->device, $this->world->cashier);
    $this->approval = ['staff_id' => $this->world->manager->id, 'pin' => '9999'];

    $this->order = orderPayload([line($this->menu->latte)]); // $3.50
    $this->postJson('/api/v1/orders', $this->order, $this->headers)->assertCreated();
});

it('voids an unpaid order with a manager, and audits it', function () {
    $url = "/api/v1/orders/{$this->order['id']}/void";

    $this->postJson($url, ['reason' => 'customer left'], $this->headers)
        ->assertStatus(403)->assertJsonPath('code', 'MANAGER_APPROVAL_REQUIRED');

    $this->postJson($url, ['reason' => 'customer left', 'approval' => $this->approval], $this->headers)
        ->assertOk()
        ->assertJsonPath('data.status', 'voided')
        ->assertJsonPath('data.void_reason', 'customer left')
        ->assertJsonPath('data.items.0.kitchen_status', 'cancelled');

    // Voiding again is a no-op; paying a voided order is refused.
    $this->postJson($url, ['reason' => 'again'], $this->headers)->assertOk();
    $this->postJson("/api/v1/orders/{$this->order['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => 350], $this->headers)
        ->assertStatus(409)->assertJsonPath('code', 'ORDER_CLOSED');

    $log = asTenant($this->world->tenant, fn () => AuditLog::query()->where('action', 'order.voided')->sole());
    expect($log->approved_by_staff_id)->toBe($this->world->manager->id)
        ->and($log->subject_id)->toBe($this->order['id']);
});

it('refuses to void an order with payments', function () {
    $this->postJson("/api/v1/orders/{$this->order['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => 100], $this->headers);

    $this->postJson("/api/v1/orders/{$this->order['id']}/void", ['reason' => 'x', 'approval' => $this->approval], $this->headers)
        ->assertStatus(409)->assertJsonPath('code', 'ORDER_HAS_PAYMENTS');
});

it('refunds a paid order in part and then in full, with a manager', function () {
    openShift($this->headers, 5000, 100000);
    $this->postJson("/api/v1/orders/{$this->order['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'cash', 'tendered_usd_cents' => 350], $this->headers)->assertCreated();
    $url = "/api/v1/orders/{$this->order['id']}/refunds";

    $this->postJson($url, ['id' => (string) Str::uuid(), 'amount_usd_cents' => 100, 'reason' => 'cold'], $this->headers)
        ->assertStatus(403);

    $partial = ['id' => (string) Str::uuid(), 'amount_usd_cents' => 100, 'reason' => 'cold', 'currency' => 'khr', 'approval' => $this->approval];
    $this->postJson($url, $partial, $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.amount_khr', 4000)
        ->assertJsonPath('order.status', 'paid')
        ->assertJsonPath('order.refunded_usd_cents', 100);

    // Idempotent.
    $this->postJson($url, $partial, $this->headers)->assertOk()->assertJsonPath('order.refunded_usd_cents', 100);

    $this->postJson($url, ['id' => (string) Str::uuid(), 'amount_usd_cents' => 251, 'reason' => 'x', 'approval' => $this->approval], $this->headers)
        ->assertStatus(422)->assertJsonPath('code', 'REFUND_EXCEEDS_PAID');

    $this->postJson($url, ['id' => (string) Str::uuid(), 'amount_usd_cents' => 250, 'reason' => 'x', 'approval' => $this->approval], $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.amount_khr', 0)
        ->assertJsonPath('order.status', 'refunded')
        ->assertJsonCount(2, 'order.refunds');

    $this->getJson("/api/v1/orders/{$this->order['id']}", $this->headers)
        ->assertJsonPath('data.refunds.0.reason', 'cold')
        ->assertJsonPath('data.refunds.0.amount_khr', 4000)
        ->assertJsonPath('data.refunds.1.amount_usd_cents', 250);

    expect(asTenant($this->world->tenant, fn () => AuditLog::query()->where('action', 'order.refunded')->count()))->toBe(2);
});

it('refuses to refund an unpaid order', function () {
    $this->postJson("/api/v1/orders/{$this->order['id']}/refunds", ['id' => (string) Str::uuid(), 'amount_usd_cents' => 100, 'reason' => 'x', 'method' => 'other', 'approval' => $this->approval], $this->headers)
        ->assertStatus(409)->assertJsonPath('code', 'ORDER_NOT_PAID');
});

it('needs an open shift for a cash refund', function () {
    $this->postJson("/api/v1/orders/{$this->order['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => 350], $this->headers);

    $this->postJson("/api/v1/orders/{$this->order['id']}/refunds", ['id' => (string) Str::uuid(), 'amount_usd_cents' => 100, 'reason' => 'x', 'approval' => $this->approval], $this->headers)
        ->assertStatus(409)->assertJsonPath('code', 'SHIFT_NOT_OPEN');

    $this->postJson("/api/v1/orders/{$this->order['id']}/refunds", ['id' => (string) Str::uuid(), 'amount_usd_cents' => 100, 'reason' => 'x', 'method' => 'other', 'approval' => $this->approval], $this->headers)
        ->assertCreated();
});
