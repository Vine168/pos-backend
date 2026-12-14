<?php

declare(strict_types=1);

use App\Models\AuditLog;
use App\Models\Device;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->world = world();
    $this->menu = menu($this->world);
    $this->headers = deviceHeaders($this->world->device, $this->world->cashier);
});

it('opens one shift per device and reports the current one', function () {
    $this->getJson('/api/v1/shifts/current', $this->headers)->assertOk()->assertJsonPath('data', null);

    $body = ['id' => (string) Str::uuid(), 'opening_cash_usd_cents' => 2000, 'opening_cash_khr' => 50000];
    $this->postJson('/api/v1/shifts', $body, $this->headers)->assertCreated()->assertJsonPath('data.status', 'open');
    $this->postJson('/api/v1/shifts', $body, $this->headers)->assertOk();

    $this->postJson('/api/v1/shifts', ['id' => (string) Str::uuid()] + $body, $this->headers)
        ->assertStatus(409)->assertJsonPath('code', 'SHIFT_ALREADY_OPEN');

    $this->getJson('/api/v1/shifts/current', $this->headers)
        ->assertJsonPath('data.id', $body['id'])
        ->assertJsonPath('data.expected_cash_usd_cents', 2000)
        ->assertJsonPath('data.expected_cash_khr', 50000);
});

it('works out the expected cash per currency and the variance at close', function () {
    $shift = openShift($this->headers, 2000, 50000);

    $a = orderPayload([line($this->menu->latte)]);
    $b = orderPayload([line($this->menu->latte)]);
    $c = orderPayload([line($this->menu->latte)]);
    foreach ([$a, $b, $c] as $order) {
        $this->postJson('/api/v1/orders', $order, $this->headers)->assertCreated();
    }

    // $5 in, ៛6,000 change out.
    $this->postJson("/api/v1/orders/{$a['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'cash', 'tendered_usd_cents' => 500], $this->headers)->assertCreated();
    // ៛20,000 in, ៛6,000 change out.
    $this->postJson("/api/v1/orders/{$b['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'cash', 'tendered_khr' => 20000], $this->headers)->assertCreated();
    // Card: not in the drawer.
    $this->postJson("/api/v1/orders/{$c['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'card', 'amount_usd_cents' => 350], $this->headers)->assertCreated();

    $this->postJson("/api/v1/shifts/{$shift}/cash-movements", ['id' => (string) Str::uuid(), 'type' => 'out', 'amount_usd_cents' => 200, 'amount_khr' => 0, 'reason' => 'ice'], $this->headers)->assertCreated();
    $this->postJson("/api/v1/shifts/{$shift}/cash-movements", ['id' => (string) Str::uuid(), 'type' => 'in', 'amount_usd_cents' => 0, 'amount_khr' => 10000, 'reason' => 'float'], $this->headers)->assertCreated();

    // Refund $1 of order B in riel (៛4,000) — manager signed in.
    $manager = deviceHeaders($this->world->device, $this->world->manager);
    $this->postJson("/api/v1/orders/{$b['id']}/refunds", ['id' => (string) Str::uuid(), 'amount_usd_cents' => 100, 'currency' => 'khr', 'reason' => 'spill'], $manager)->assertCreated();

    // usd: 2000 + 500 − 200 = 2300; khr: 50000 − 6000 + 14000 + 10000 − 4000 = 64000
    $this->getJson('/api/v1/shifts/current', $manager)
        ->assertJsonPath('data.expected_cash_usd_cents', 2300)
        ->assertJsonPath('data.expected_cash_khr', 64000)
        ->assertJsonPath('data.cash_summary.cash_sales', ['usd_cents' => 500, 'khr' => 8000])
        ->assertJsonPath('data.cash_summary.cash_refunds', ['usd_cents' => 0, 'khr' => 4000])
        ->assertJsonPath('data.cash_summary.cash_in', ['usd_cents' => 0, 'khr' => 10000])
        ->assertJsonPath('data.cash_summary.cash_out', ['usd_cents' => 200, 'khr' => 0])
        ->assertJsonPath('data.cash_summary.other_payments', [['method' => 'card', 'usd_cents' => 350, 'count' => 1]])
        ->assertJsonPath('data.cash_summary.orders', 3);

    // $2 short + ៛4,000 short = $3 short: needs a note.
    $close = ['counted_cash_usd_cents' => 2100, 'counted_cash_khr' => 60000];
    $this->postJson("/api/v1/shifts/{$shift}/close", $close, $manager)
        ->assertStatus(422)->assertJsonPath('code', 'VARIANCE_NOTE_REQUIRED');

    $this->postJson("/api/v1/shifts/{$shift}/close", $close + ['variance_note' => 'paid the ice man twice'], $manager)
        ->assertOk()
        ->assertJsonPath('data.status', 'closed')
        ->assertJsonPath('data.variance_usd_cents', -200)
        ->assertJsonPath('data.variance_khr', -4000)
        ->assertJsonPath('data.variance_total_usd_cents', -300)
        ->assertJsonPath('data.closed_by', $this->world->manager->id);

    // Closed: no more cash movements; closing again changes nothing.
    $this->postJson("/api/v1/shifts/{$shift}/cash-movements", ['id' => (string) Str::uuid(), 'type' => 'in', 'amount_usd_cents' => 1, 'amount_khr' => 0, 'reason' => 'x'], $manager)
        ->assertStatus(409)->assertJsonPath('code', 'SHIFT_CLOSED');
    $this->postJson("/api/v1/shifts/{$shift}/close", ['counted_cash_usd_cents' => 0, 'counted_cash_khr' => 0], $manager)
        ->assertOk()->assertJsonPath('data.counted_cash_usd_cents', 2100);
});

it('closes without a note when the cash matches (within $1)', function () {
    $shift = openShift($this->headers, 1000, 0);

    $this->postJson("/api/v1/shifts/{$shift}/close", ['counted_cash_usd_cents' => 950, 'counted_cash_khr' => 0], $this->headers)
        ->assertOk()->assertJsonPath('data.variance_total_usd_cents', -50);
});

it('audits drawer opens and cash movements', function () {
    openShift($this->headers);

    $this->postJson('/api/v1/drawer-open', ['reason' => 'change for a customer'], $this->headers)->assertNoContent();

    $log = asTenant($this->world->tenant, fn () => AuditLog::query()->where('action', 'cash_drawer.opened')->sole());
    expect($log->data['cause'])->toBe('no_sale')
        ->and($log->actor_id)->toBe($this->world->cashier->id);
});

it('keeps shifts to their own device', function () {
    $shift = openShift($this->headers);
    $other = asTenant($this->world->tenant, fn () => Device::factory()->create(['branch_id' => $this->world->branch->id]));

    $this->postJson("/api/v1/shifts/{$shift}/close", ['counted_cash_usd_cents' => 0, 'counted_cash_khr' => 0], deviceHeaders($other, $this->world->cashier))
        ->assertNotFound();
});
