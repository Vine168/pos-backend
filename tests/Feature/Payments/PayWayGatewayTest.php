<?php

declare(strict_types=1);

use App\Actions\Payments\ApplyGatewayResult;
use App\Actions\Payments\ConnectPayWay;
use App\Enums\KhqrMethod;
use App\Enums\PaymentStatus;
use App\Jobs\CheckKhqrPayment;
use App\Models\Payment;
use App\Services\Payments\Gateways\PayWayGateway;
use App\Services\Payments\PaymentGateways;
use App\Services\Payments\PayWay\PayWayClient;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

const PW_BASE = 'https://checkout-sandbox.payway.com.kh/api/payment-gateway/v1/payments/';

beforeEach(function () {
    Queue::fake([CheckKhqrPayment::class]);
    config([
        'payments.khqr_gateway' => 'payway',
        'payments.gateways.payway.base_url' => 'https://checkout-sandbox.payway.com.kh',
        'payments.gateways.payway.qr_template' => 'template3_color',
    ]);

    $this->world = world();
    $this->world->tenant->update(['payway_credentials' => ['merchant_id' => 'shopmid', 'api_key' => 'shop-secret']]);
    $this->menu = menu($this->world);
    $this->headers = deviceHeaders($this->world->device, $this->world->cashier);

    $this->order = orderPayload([line($this->menu->latte)]); // $3.50 = ៛14,000
    $this->postJson('/api/v1/orders', $this->order, $this->headers)->assertCreated();
});

function paywayQr(string $orderId, array $headers, string $currency = 'usd'): Illuminate\Testing\TestResponse
{
    return test()->postJson("/api/v1/orders/{$orderId}/payments", ['id' => (string) Str::uuid(), 'method' => 'khqr', 'currency' => $currency], $headers);
}

function qrOk(): array
{
    return ['qrString' => '00020101021230510016abaakhppxxx@abaa', 'qrImage' => 'data:image/png;base64,AAA', 'abapay_deeplink' => 'abamobilebank://x', 'amount' => 3.5, 'currency' => 'USD', 'status' => ['code' => '0', 'message' => 'Success.', 'tran_id' => 't', 'trace_id' => 'trace-1']];
}

function checked(string $status, float $total = 3.5): array
{
    return ['data' => ['payment_status_code' => 0, 'total_amount' => $total, 'payment_status' => $status, 'apv' => '123456', 'transaction_date' => '2026-12-15 10:00:00'], 'status' => ['code' => '00', 'message' => 'Success!']];
}

function pollOnce(string $paymentId, object $tenant): void
{
    asTenant($tenant, fn () => (new CheckKhqrPayment($paymentId))->handle(app(PaymentGateways::class), app(ApplyGatewayResult::class)));
}

it('creates a real KHQR with the shop’s own PayWay account, signed as documented', function () {
    Http::fake([PW_BASE.'generate-qr' => Http::response(qrOk())]);

    $response = paywayQr($this->order['id'], $this->headers)
        ->assertCreated()
        ->assertJsonPath('data.provider', 'payway')
        ->assertJsonPath('data.status', 'pending')
        ->assertJsonPath('data.qr_payload', '00020101021230510016abaakhppxxx@abaa');

    $tranId = substr(str_replace('-', '', $response->json('data.id')), 0, 20);

    Http::assertSent(function (HttpRequest $request) use ($tranId) {
        $body = $request->data();
        $expected = PayWayClient::hash($body['req_time'].'shopmid'.$tranId.'3.50'.'purchase'.'abapay_khqr'.'USD'.$body['lifetime'].'template3_color', 'shop-secret');

        return $body['merchant_id'] === 'shopmid'
            && $body['tran_id'] === $tranId
            && $body['amount'] === '3.50'
            && $body['currency'] === 'USD'
            && $body['payment_option'] === 'abapay_khqr'
            && $body['lifetime'] >= 3
            && ! array_key_exists('callback_url', $body) // http://localhost: PayWay cannot call it back
            && $body['hash'] === $expected;
    });

    expect(asTenant($this->world->tenant, fn () => Payment::query()->findOrFail($response->json('data.id'))->provider_ref))->toBe($tranId);
});

it('asks for whole riel on a riel QR and sends the https callback address', function () {
    config(['app.url' => 'https://pos.example.com']);
    Http::fake([PW_BASE.'generate-qr' => Http::response(qrOk())]);

    paywayQr($this->order['id'], $this->headers, 'khr')->assertCreated();

    Http::assertSent(fn (HttpRequest $r) => $r['amount'] === '14000' && $r['currency'] === 'KHR'
        && base64_decode($r['callback_url']) === 'https://pos.example.com/webhooks/payments/payway');
});

it('fails the payment when PayWay refuses the QR', function () {
    Http::fake([PW_BASE.'generate-qr' => Http::response(['status' => ['code' => '12', 'message' => 'Payment currency is not allowed.']], 403)]);

    paywayQr($this->order['id'], $this->headers, 'khr')->assertStatus(502)->assertJsonPath('code', 'PAYMENT_GATEWAY_ERROR');

    expect(asTenant($this->world->tenant, fn () => Payment::query()->latest()->first()->status))->toBe(PaymentStatus::Failed);
});

it('does not offer KHQR to a shop that has not connected PayWay', function () {
    $this->world->tenant->update(['payway_credentials' => null]);
    Http::fake();

    paywayQr($this->order['id'], $this->headers)->assertStatus(422)->assertJsonPath('code', 'PAYMENT_METHOD_NOT_SUPPORTED');
    Http::assertNothingSent();
});

it('uses the platform sandbox account only when allowed, never in production', function () {
    $this->world->tenant->update(['payway_credentials' => null]);
    config(['payments.gateways.payway.use_platform_account' => true, 'payments.gateways.payway.merchant_id' => 'platformmid', 'payments.gateways.payway.api_key' => 'platform-secret']);
    Http::fake([PW_BASE.'generate-qr' => Http::response(qrOk())]);

    paywayQr($this->order['id'], $this->headers)->assertCreated();
    Http::assertSent(fn (HttpRequest $r) => $r['merchant_id'] === 'platformmid');

    app()->detectEnvironment(fn () => 'production');
    expect(asTenant($this->world->tenant, fn () => app(PayWayGateway::class)->isReady()))->toBeFalse();
});

it('confirms only when Check transaction says APPROVED', function () {
    Http::fakeSequence(PW_BASE.'*')->push(qrOk())->push(checked('PENDING'))->push(checked('APPROVED'));
    $id = paywayQr($this->order['id'], $this->headers)->json('data.id');

    pollOnce($id, $this->world->tenant);
    $this->getJson("/api/v1/payments/{$id}", $this->headers)->assertJsonPath('data.status', 'pending');

    pollOnce($id, $this->world->tenant);
    $this->getJson("/api/v1/payments/{$id}", $this->headers)->assertJsonPath('data.status', 'confirmed');
    $this->getJson("/api/v1/orders/{$this->order['id']}", $this->headers)->assertJsonPath('data.status', 'paid');

    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), 'check-transaction-2')
        && $r['hash'] === PayWayClient::hash($r['req_time'].'shopmid'.$r['tran_id'], 'shop-secret'));
});

it('does not credit an APPROVED transaction for the wrong amount', function () {
    Http::fakeSequence(PW_BASE.'*')->push(qrOk())->push(checked('APPROVED', 0.01));
    $id = paywayQr($this->order['id'], $this->headers)->json('data.id');

    pollOnce($id, $this->world->tenant);

    $this->getJson("/api/v1/orders/{$this->order['id']}", $this->headers)->assertJsonPath('data.paid_usd_cents', 0);
    expect(asTenant($this->world->tenant, fn () => Payment::query()->findOrFail($id)->events()->where('type', 'amount_mismatch')->count()))->toBe(1);
});

it('marks a cancelled PayWay transaction failed', function () {
    Http::fakeSequence(PW_BASE.'*')->push(qrOk())->push(checked('CANCELLED'));
    $id = paywayQr($this->order['id'], $this->headers)->json('data.id');

    pollOnce($id, $this->world->tenant);

    $this->getJson("/api/v1/payments/{$id}", $this->headers)->assertJsonPath('data.status', 'failed');
});

it('never trusts the callback body: it asks PayWay before confirming', function () {
    Http::fakeSequence(PW_BASE.'*')->push(qrOk())->push(checked('PENDING'))->push(checked('APPROVED'));
    $id = paywayQr($this->order['id'], $this->headers)->json('data.id');
    $tranId = substr(str_replace('-', '', $id), 0, 20);

    // A forged "paid" callback: PayWay still says PENDING.
    $this->postJson('/webhooks/payments/payway', ['tran_id' => $tranId, 'status' => '0', 'payment_amount' => 3.5])->assertOk();
    $this->getJson("/api/v1/payments/{$id}", $this->headers)->assertJsonPath('data.status', 'pending');

    $this->postJson('/webhooks/payments/payway', ['tran_id' => $tranId, 'status' => '0'])->assertOk();
    $this->getJson("/api/v1/payments/{$id}", $this->headers)->assertJsonPath('data.status', 'confirmed');
});

it('rejects a callback without a usable tran_id and ignores unknown ones', function () {
    Http::fake();

    $this->postJson('/webhooks/payments/payway', ['status' => '0'])->assertStatus(401);
    $this->postJson('/webhooks/payments/payway', ['tran_id' => 'nosuchtran'])->assertOk()->assertJsonPath('received', true);
    Http::assertNothingSent();
});

it('connects a PayWay account only after PayWay accepts it, and keeps the key encrypted', function () {
    $this->world->tenant->update(['payway_credentials' => null, 'khqr' => null]);
    Http::fakeSequence(PW_BASE.'*')
        ->push(['status' => ['code' => '1', 'message' => 'Wrong hash.']], 400)
        ->push(qrOk())
        ->push(['status' => ['code' => '00', 'message' => 'Success!']]);

    $connect = app(ConnectPayWay::class);
    expect($connect->handle($this->world->tenant, 'shopmid', 'wrong'))->toBe('Wrong hash.')
        ->and($this->world->tenant->fresh()->payway_credentials)->toBeNull();

    expect($connect->handle($this->world->tenant, 'shopmid', 'shop-secret'))->toBeNull();

    $tenant = $this->world->tenant->fresh();
    expect($tenant->payway_credentials)->toBe(['merchant_id' => 'shopmid', 'api_key' => 'shop-secret'])
        ->and(DB::table('tenants')->where('id', $tenant->id)->value('payway_credentials'))->not->toContain('shop-secret')
        ->and($tenant->khqr['method'])->toBe(KhqrMethod::Gateway->value)
        ->and($tenant->toArray())->not->toHaveKey('payway_credentials');

    Http::assertSent(fn (HttpRequest $r) => str_ends_with($r->url(), 'close-transaction'));
});
