<?php

declare(strict_types=1);

namespace App\Services\Payments\Gateways;

use App\Enums\Currency;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\Payments\GatewayResult;
use App\Services\Payments\InvalidWebhookSignature;
use App\Services\Payments\KhqrCharge;
use App\Services\Payments\KhqrRequest;
use App\Services\Payments\PaymentGateway;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Stand-in provider for development and tests. NOT KHQR: its "QR payload" is a
 * readable string no bank app understands, and nothing here mirrors a real
 * provider's API. Mark a charge paid with `php artisan pos:fake-pay {payment}`
 * or FakeGateway::settle(), or by sending a webhook signed with
 * PAYMENTS_FAKE_WEBHOOK_SECRET:
 *
 *   POST /webhooks/payments/fake   X-Fake-Signature: hex(hmac_sha256(body, secret))
 *   {"ref": "fake_…", "status": "paid" | "failed", "amount": 350, "currency": "usd"}
 *
 * Disabled in production unless PAYMENTS_FAKE_ENABLED=true.
 */
final class FakeGateway implements PaymentGateway
{
    public const string NAME = 'fake';

    public const string SIGNATURE_HEADER = 'X-Fake-Signature';

    public function name(): string
    {
        return self::NAME;
    }

    public function createKhqr(KhqrRequest $request): KhqrCharge
    {
        $ref = 'fake_'.$request->paymentId;

        Cache::put(self::key($ref), [
            'status' => PaymentStatus::Pending->value,
            'amount' => $request->amount,
            'currency' => $request->currency->value,
        ], $request->expiresAt->addHour());

        return new KhqrCharge(
            providerRef: $ref,
            qrPayload: sprintf('FAKE-KHQR|%s|%s|%d|%s', $request->merchantName, strtoupper($request->currency->value), $request->amount, $request->billNumber),
            expiresAt: $request->expiresAt,
            raw: ['ref' => $ref],
        );
    }

    public function checkStatus(Payment $payment): GatewayResult
    {
        $ref = (string) $payment->provider_ref;
        /** @var array{status: string, amount: int, currency: string}|null $state */
        $state = Cache::get(self::key($ref));

        if ($state === null) {
            return new GatewayResult($ref, PaymentStatus::Pending, raw: ['found' => false]);
        }

        return new GatewayResult($ref, PaymentStatus::from($state['status']), $state['amount'], Currency::from($state['currency']), $state);
    }

    public function handleWebhook(Request $request): GatewayResult
    {
        $secret = (string) config('payments.gateways.fake.webhook_secret');
        $signature = (string) $request->header(self::SIGNATURE_HEADER);

        if ($secret === '' || ! hash_equals(hash_hmac('sha256', $request->getContent(), $secret), $signature)) {
            throw new InvalidWebhookSignature;
        }

        $status = match ($request->input('status')) {
            'paid' => PaymentStatus::Confirmed,
            'failed' => PaymentStatus::Failed,
            default => PaymentStatus::Pending,
        };

        $currency = Currency::tryFrom((string) $request->input('currency'));

        return new GatewayResult(
            providerRef: (string) $request->input('ref'),
            status: $status,
            amount: is_numeric($request->input('amount')) ? (int) $request->input('amount') : null,
            currency: $currency,
            raw: $request->only(['ref', 'status', 'amount', 'currency']),
        );
    }

    /**
     * Simulates the customer paying (or the bank refusing) a fake charge.
     */
    public static function settle(string $providerRef, PaymentStatus $status = PaymentStatus::Confirmed, ?int $amount = null): void
    {
        /** @var array{status: string, amount: int, currency: string}|null $state */
        $state = Cache::get(self::key($providerRef));

        if ($state !== null) {
            Cache::put(self::key($providerRef), ['status' => $status->value, 'amount' => $amount ?? $state['amount']] + $state, CarbonImmutable::now()->addHour());
        }
    }

    private static function key(string $ref): string
    {
        return 'fake-gateway:'.$ref;
    }
}
