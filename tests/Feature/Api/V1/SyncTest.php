<?php

declare(strict_types=1);

use App\Models\Order;
use App\Models\Payment;
use App\Models\Shift;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->world = world();
    $this->menu = menu($this->world);
    $this->headers = deviceHeaders($this->world->device, $this->world->cashier);
});

it('replays an offline session in order and is safe to resend', function () {
    $shiftId = (string) Str::uuid();
    $order = orderPayload([line($this->menu->latte)], ['opened_at' => now()->subHour()->toIso8601ZuluString()]);

    $operations = [
        ['op' => 'shift.open', 'data' => ['id' => $shiftId, 'opening_cash_usd_cents' => 1000, 'opening_cash_khr' => 0]],
        ['op' => 'order.save', 'data' => $order],
        ['op' => 'payment.create', 'order_id' => $order['id'], 'data' => ['id' => (string) Str::uuid(), 'method' => 'cash', 'tendered_usd_cents' => 350]],
        ['op' => 'cash_movement.create', 'shift_id' => $shiftId, 'data' => ['id' => (string) Str::uuid(), 'type' => 'out', 'amount_usd_cents' => 100, 'amount_khr' => 0, 'reason' => 'ice']],
        ['op' => 'shift.close', 'shift_id' => $shiftId, 'data' => ['counted_cash_usd_cents' => 1250, 'counted_cash_khr' => 0]],
    ];

    $this->postJson('/api/v1/sync', ['operations' => $operations], $this->headers)
        ->assertOk()
        ->assertJsonPath('results.0.status', 201)
        ->assertJsonPath('results.1.status', 201)
        ->assertJsonPath('results.1.data.number', 1)
        ->assertJsonPath('results.2.status', 201)
        ->assertJsonPath('results.2.data.amount_usd_cents', 350)
        ->assertJsonPath('results.3.status', 201)
        ->assertJsonPath('results.4.status', 200)
        ->assertJsonPath('results.4.data.variance_total_usd_cents', 0);

    // Resending the same batch changes nothing.
    $this->postJson('/api/v1/sync', ['operations' => $operations], $this->headers)
        ->assertOk()
        ->assertJsonPath('results.0.status', 200)
        ->assertJsonPath('results.1.status', 200)
        ->assertJsonPath('results.1.data.status', 'paid')
        ->assertJsonPath('results.2.status', 200);

    asTenant($this->world->tenant, function () {
        expect(Order::query()->count())->toBe(1)
            ->and(Payment::query()->count())->toBe(1)
            ->and(Shift::query()->sole()->closed_at)->not->toBeNull();
    });
});

it('reports each failed operation and carries on with the rest', function () {
    $order = orderPayload([line($this->menu->croissant)]);

    $this->postJson('/api/v1/sync', ['operations' => [
        ['op' => 'payment.create', 'order_id' => (string) Str::uuid(), 'data' => ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => 1]],
        ['op' => 'order.save', 'data' => ['id' => 'bad']],
        ['op' => 'order.save', 'data' => $order],
        ['op' => 'payment.create', 'order_id' => $order['id'], 'data' => ['id' => (string) Str::uuid(), 'method' => 'cash', 'tendered_usd_cents' => 200]],
        ['op' => 'order.void', 'order_id' => $order['id'], 'data' => ['reason' => 'x']],
    ]], $this->headers)
        ->assertOk()
        ->assertJsonPath('results.0.status', 404)
        ->assertJsonPath('results.0.code', 'NOT_FOUND')
        ->assertJsonPath('results.1.status', 422)
        ->assertJsonPath('results.1.code', 'VALIDATION_FAILED')
        ->assertJsonStructure(['results' => [1 => ['errors' => ['items']]]])
        ->assertJsonPath('results.2.status', 201)
        ->assertJsonPath('results.3.code', 'SHIFT_NOT_OPEN')
        ->assertJsonPath('results.4.code', 'MANAGER_APPROVAL_REQUIRED');
});

it('validates the batch', function () {
    $this->postJson('/api/v1/sync', ['operations' => [['op' => 'nope']]], $this->headers)
        ->assertStatus(422)->assertJsonValidationErrors(['operations.0.op']);
});
