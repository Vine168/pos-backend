<?php

declare(strict_types=1);

use App\Enums\PaymentStatus;
use App\Events\OrderUpdated;
use App\Events\PaymentConfirmed;
use App\Jobs\CheckKhqrPayment;
use App\Models\AuditLog;
use App\Models\Payment;
use App\Services\Payments\GatewayException;
use App\Services\Payments\GatewayResult;
use App\Services\Payments\Gateways\FakeGateway;
use App\Services\Payments\KhqrCharge;
use App\Services\Payments\KhqrRequest;
use App\Services\Payments\PaymentGateway;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function () {
    Queue::fake([CheckKhqrPayment::class]);
    config(['payments.gateways.fake.webhook_secret' => 'test-secret']);

    $this->world = world();
    $this->menu = menu($this->world);
    $this->headers = deviceHeaders($this->world->device, $this->world->cashier);

    $this->order = orderPayload([line($this->menu->latte)]); // $3.50 = ៛14,000
    $this->postJson('/api/v1/orders', $this->order, $this->headers)->assertCreated();
});

function khqr(string $orderId, array $headers, string $currency = 'usd', ?string $id = null): Illuminate\Testing\TestResponse
{
    return test()->postJson("/api/v1/orders/{$orderId}/payments", ['id' => $id ?? (string) Str::uuid(), 'method' => 'khqr', 'currency' => $currency], $headers);
}

/** Sends a fake-gateway webhook, signed unless told otherwise. */
function fakeWebhook(array $body, ?string $secret = 'test-secret'): Illuminate\Testing\TestResponse
{
    $json = json_encode($body, JSON_THROW_ON_ERROR);
    $signature = $secret !== null ? hash_hmac('sha256', $json, $secret) : 'nope';

    return test()->call('POST', '/webhooks/payments/fake', [], [], [], [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
        'HTTP_X_FAKE_SIGNATURE' => $signature,
    ], $json);
}

it('creates a pending KHQR payment for what is due, without crediting the order', function () {
    $response = khqr($this->order['id'], $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.method', 'khqr')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.amount_usd_cents', 350)
        ->assertJsonPath('data.currency', 'usd')
        ->assertJsonPath('data.provider', 'fake')
        ->assertJsonPath('order.status', 'open')
        ->assertJsonPath('order.paid_usd_cents', 0);

    expect($response->json('data.qr_payload'))->toStartWith('FAKE-KHQR|')
        ->and($response->json('data.expires_at'))->not->toBeNull();

    Queue::assertPushed(CheckKhqrPayment::class, fn (CheckKhqrPayment $job) => $job->paymentId === $response->json('data.id'));
});

it('charges the rounded riel price for a KHQR in riel', function () {
    asTenant($this->world->tenant, fn () => $this->world->tenant->update(['khr_rounding_unit' => 1000]));
    $order = orderPayload([line($this->menu->latte, 1, ['modifier_ids' => [$this->menu->pearl->id]])]); // $3.75 = ៛15,000
    $this->postJson('/api/v1/orders', $order, $this->headers);

    khqr($order['id'], $this->headers, 'khr')
        ->assertCreated()
        ->assertJsonPath('data.amount_khr', 15000)
        ->assertJsonPath('data.currency', 'khr');
});

it('confirms when the server polls the provider, and broadcasts it', function () {
    Event::fake([PaymentConfirmed::class, OrderUpdated::class]);
    $id = khqr($this->order['id'], $this->headers)->json('data.id');
    $payment = asTenant($this->world->tenant, fn () => Payment::query()->findOrFail($id));

    // Still pending: the poll re-queues itself.
    asTenant($this->world->tenant, fn () => (new CheckKhqrPayment($id))->handle(app(App\Services\Payments\PaymentGateways::class), app(App\Actions\Payments\ApplyGatewayResult::class)));
    Queue::assertPushed(CheckKhqrPayment::class, fn (CheckKhqrPayment $job) => $job->attempt === 2);

    FakeGateway::settle($payment->provider_ref);
    asTenant($this->world->tenant, fn () => (new CheckKhqrPayment($id, 2))->handle(app(App\Services\Payments\PaymentGateways::class), app(App\Actions\Payments\ApplyGatewayResult::class)));

    $this->getJson("/api/v1/payments/{$id}", $this->headers)
        ->assertJsonPath('data.status', 'confirmed')
        ->assertJsonPath('data.qr_payload', null);
    $this->getJson("/api/v1/orders/{$this->order['id']}", $this->headers)->assertJsonPath('data.status', 'paid');

    Event::assertDispatched(PaymentConfirmed::class, fn (PaymentConfirmed $e) => $e->payload['payment']['id'] === $id
        && $e->broadcastOn()[0]->name === "private-tenant.{$this->world->tenant->id}.branch.{$this->world->branch->id}");
});

it('checks the provider on demand', function () {
    $id = khqr($this->order['id'], $this->headers)->json('data.id');
    $this->postJson("/api/v1/payments/{$id}/check", [], $this->headers)->assertOk()->assertJsonPath('data.status', 'pending');

    FakeGateway::settle('fake_'.$id);
    $this->postJson("/api/v1/payments/{$id}/check", [], $this->headers)->assertOk()->assertJsonPath('data.status', 'confirmed');
});

it('confirms from a signed webhook, once, however often it is sent', function () {
    $id = khqr($this->order['id'], $this->headers)->json('data.id');
    $body = ['ref' => 'fake_'.$id, 'status' => 'paid', 'amount' => 350, 'currency' => 'usd'];

    fakeWebhook($body)->assertOk()->assertJsonPath('received', true);
    fakeWebhook($body)->assertOk();

    asTenant($this->world->tenant, function () use ($id) {
        $payment = Payment::query()->with('order')->findOrFail($id);
        expect($payment->status)->toBe(PaymentStatus::Confirmed)
            ->and($payment->order->paid_usd_cents)->toBe(350)
            ->and($payment->events()->where('type', 'confirmed')->count())->toBe(1)
            ->and($payment->events()->where('type', 'webhook')->count())->toBe(2);
    });
});

it('rejects webhooks with a bad or missing signature', function () {
    $id = khqr($this->order['id'], $this->headers)->json('data.id');

    fakeWebhook(['ref' => 'fake_'.$id, 'status' => 'paid'], secret: null)
        ->assertStatus(401)->assertJsonPath('code', 'WEBHOOK_SIGNATURE_INVALID');
    fakeWebhook(['ref' => 'fake_'.$id, 'status' => 'paid'], secret: 'guess')->assertStatus(401);

    config(['payments.gateways.fake.webhook_secret' => null]);
    fakeWebhook(['ref' => 'fake_'.$id, 'status' => 'paid'], secret: '')->assertStatus(401);

    expect(asTenant($this->world->tenant, fn () => Payment::query()->findOrFail($id)->status))->toBe(PaymentStatus::Pending);
});

it('acknowledges webhooks for unknown references and unknown providers get 404', function () {
    fakeWebhook(['ref' => 'fake_nothing', 'status' => 'paid'])->assertOk();
    $this->postJson('/webhooks/payments/aba', [])->assertNotFound();
});

it('does not confirm a payment whose amount or currency does not match', function () {
    $id = khqr($this->order['id'], $this->headers)->json('data.id');

    fakeWebhook(['ref' => 'fake_'.$id, 'status' => 'paid', 'amount' => 1, 'currency' => 'usd'])->assertOk();

    asTenant($this->world->tenant, function () use ($id) {
        expect(Payment::query()->findOrFail($id)->status)->toBe(PaymentStatus::Failed)
            ->and(AuditLog::query()->where('action', 'payment.amount_mismatch')->count())->toBe(1);
    });
    $this->getJson("/api/v1/orders/{$this->order['id']}", $this->headers)->assertJsonPath('data.paid_usd_cents', 0);
});

it('expires an unpaid QR, and still records money that arrives late, for review', function () {
    $id = khqr($this->order['id'], $this->headers)->json('data.id');

    $this->travel(6)->minutes();
    asTenant($this->world->tenant, fn () => (new CheckKhqrPayment($id))->handle(app(App\Services\Payments\PaymentGateways::class), app(App\Actions\Payments\ApplyGatewayResult::class)));
    expect(asTenant($this->world->tenant, fn () => Payment::query()->findOrFail($id)->status))->toBe(PaymentStatus::Expired);

    fakeWebhook(['ref' => 'fake_'.$id, 'status' => 'paid', 'amount' => 350, 'currency' => 'usd'])->assertOk();

    asTenant($this->world->tenant, function () use ($id) {
        expect(Payment::query()->findOrFail($id)->status)->toBe(PaymentStatus::Confirmed)
            ->and(AuditLog::query()->where('action', 'payment.received_needs_review')->count())->toBe(1);
    });
});

it('marks the payment failed and answers 502 when the provider is down', function () {
    app()->bind(FakeGateway::class, fn () => new class implements PaymentGateway
    {
        public function name(): string
        {
            return 'fake';
        }

        public function createKhqr(KhqrRequest $request): KhqrCharge
        {
            throw new GatewayException('timeout');
        }

        public function checkStatus(Payment $payment): GatewayResult
        {
            throw new GatewayException('timeout');
        }

        public function handleWebhook(Request $request): GatewayResult
        {
            throw new GatewayException('timeout');
        }
    });

    $id = (string) Str::uuid();
    khqr($this->order['id'], $this->headers, id: $id)->assertStatus(502)->assertJsonPath('code', 'PAYMENT_GATEWAY_ERROR');

    expect(asTenant($this->world->tenant, fn () => Payment::query()->findOrFail($id)->status))->toBe(PaymentStatus::Failed);
});

it('refuses KHQR when no gateway is enabled, and in offline sync', function () {
    $this->postJson('/api/v1/sync', ['operations' => [
        ['op' => 'payment.create', 'order_id' => $this->order['id'], 'data' => ['id' => (string) Str::uuid(), 'method' => 'khqr', 'amount_usd_cents' => 350]],
    ]], $this->headers)->assertJsonPath('results.0.code', 'PAYMENT_METHOD_NOT_SUPPORTED');

    config(['payments.gateways.fake.enabled' => false]);
    khqr($this->order['id'], $this->headers)->assertStatus(422)->assertJsonPath('code', 'PAYMENT_METHOD_NOT_SUPPORTED');
});

it('lets the order be paid in cash instead while a QR is pending', function () {
    $id = khqr($this->order['id'], $this->headers)->json('data.id');
    openShift($this->headers);

    $this->postJson("/api/v1/orders/{$this->order['id']}/payments", ['id' => (string) Str::uuid(), 'method' => 'cash', 'tendered_usd_cents' => 350], $this->headers)
        ->assertCreated()->assertJsonPath('order.status', 'paid');

    // The customer pays the old QR anyway: money is recorded and flagged.
    fakeWebhook(['ref' => 'fake_'.$id, 'status' => 'paid', 'amount' => 350, 'currency' => 'usd'])->assertOk();
    expect(asTenant($this->world->tenant, fn () => AuditLog::query()->where('action', 'payment.received_needs_review')->count()))->toBe(1);
});

it('settles the newest pending fake KHQR from the command line', function () {
    $id = khqr($this->order['id'], $this->headers)->json('data.id');

    $this->artisan('pos:fake-pay')->expectsOutputToContain("Payment {$id} is now confirmed.")->assertSuccessful();

    $this->getJson("/api/v1/orders/{$this->order['id']}", $this->headers)->assertJsonPath('data.status', 'paid');
});
