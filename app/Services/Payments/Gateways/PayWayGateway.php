<?php

declare(strict_types=1);

namespace App\Services\Payments\Gateways;

use App\Enums\Currency;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Models\Tenant;
use App\Services\Payments\ChecksReadiness;
use App\Services\Payments\GatewayException;
use App\Services\Payments\GatewayResult;
use App\Services\Payments\InvalidWebhookSignature;
use App\Services\Payments\KhqrCharge;
use App\Services\Payments\KhqrRequest;
use App\Services\Payments\PaymentGateway;
use App\Services\Payments\PayWay\PayWayClient;
use App\Services\Payments\PayWay\PayWayCredentials;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * ABA PayWay KHQR (developer.payway.com.kh, "QR API"). The QR is a real KHQR
 * any Bakong member bank app can pay; the money goes to the shop's own PayWay
 * merchant account (Tenant::$payway_credentials).
 *
 * The payment's tran_id is its UUID without dashes, cut to PayWay's 20
 * characters. A payment only counts as paid when PayWay's Check transaction
 * API says APPROVED: the callback body is never trusted, it only triggers that
 * check. That keeps a forged callback harmless without relying on a callback
 * signature PayWay does not document for QR payments.
 */
final readonly class PayWayGateway implements ChecksReadiness, PaymentGateway
{
    public const string NAME = 'payway';

    public function __construct(private TenantContext $tenancy) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function isReady(): bool
    {
        return $this->credentials($this->tenancy->id()) !== null;
    }

    public static function tranId(string $paymentId): string
    {
        return substr(str_replace('-', '', $paymentId), 0, 20);
    }

    public function createKhqr(KhqrRequest $request): KhqrCharge
    {
        $credentials = $this->credentials($this->tenancy->id())
            ?? throw new GatewayException('PayWay is not connected for this shop.');

        $tranId = self::tranId($request->paymentId);
        $lifetime = max(3, (int) ceil(CarbonImmutable::now()->diffInSeconds($request->expiresAt) / 60));
        // The public address (APP_URL), not whatever host the POS device called.
        $callback = rtrim((string) config('app.url'), '/').route('webhooks.payments', ['provider' => self::NAME], false);

        $json = (new PayWayClient($credentials))->generateQr([
            'tran_id' => $tranId,
            'amount' => self::amount($request->amount, $request->currency),
            'purchase_type' => 'purchase',
            'payment_option' => 'abapay_khqr',
            // PayWay can only call back a public https address; local dev relies on polling.
            'callback_url' => str_starts_with($callback, 'https://') ? base64_encode($callback) : '',
            'currency' => strtoupper($request->currency->value),
            'lifetime' => $lifetime,
            'qr_image_template' => (string) config('payments.gateways.payway.qr_template'),
        ]);

        if (self::code($json) !== '0' || ! is_string($json['qrString'] ?? null)) {
            throw new GatewayException('PayWay refused the QR: '.self::message($json));
        }

        return new KhqrCharge(
            providerRef: $tranId,
            qrPayload: $json['qrString'],
            expiresAt: CarbonImmutable::now()->addMinutes($lifetime),
            raw: ['tran_id' => $tranId, 'trace_id' => data_get($json, 'status.trace_id'), 'amount' => $json['amount'] ?? null, 'currency' => $json['currency'] ?? null],
        );
    }

    public function checkStatus(Payment $payment): GatewayResult
    {
        $ref = (string) $payment->provider_ref;
        $credentials = $this->credentials($payment->tenant_id)
            ?? throw new GatewayException('PayWay is not connected for this shop.');

        $json = (new PayWayClient($credentials))->checkTransaction($ref);
        $code = self::code($json);

        // Not created yet on PayWay's side, or already purged: still waiting as far as we know.
        if ($code === '6') {
            return new GatewayResult($ref, PaymentStatus::Pending, raw: ['found' => false]);
        }

        if ($code !== '00') {
            throw new GatewayException('PayWay check failed: '.self::message($json));
        }

        $state = strtoupper((string) data_get($json, 'data.payment_status'));
        $currency = Currency::from($payment->currency);
        $total = data_get($json, 'data.total_amount');

        $status = match ($state) {
            'APPROVED', 'PAID', 'COMPLETED', 'REFUNDED' => PaymentStatus::Confirmed,
            'DECLINED', 'CANCELLED', 'FAILED' => PaymentStatus::Failed,
            default => PaymentStatus::Pending,
        };

        return new GatewayResult(
            providerRef: $ref,
            status: $status,
            amount: $status === PaymentStatus::Confirmed && is_numeric($total) ? self::minor((float) $total, $currency) : null,
            currency: $status === PaymentStatus::Confirmed ? $currency : null,
            raw: ['payment_status' => $state, 'apv' => data_get($json, 'data.apv'), 'total_amount' => $total, 'transaction_date' => data_get($json, 'data.transaction_date')],
        );
    }

    /**
     * PayWay's callback (POST JSON with tran_id). The answer comes from Check
     * transaction, never from the callback body.
     */
    public function handleWebhook(Request $request): GatewayResult
    {
        $tranId = $request->input('tran_id');

        if (! is_string($tranId) || ! preg_match('/^[A-Za-z0-9_-]{1,20}$/', $tranId)) {
            throw new InvalidWebhookSignature;
        }

        /** @var Payment|null $payment */
        $payment = $this->tenancy->withoutTenancy(fn () => Payment::query()
            ->where('provider', self::NAME)
            ->where('provider_ref', $tranId)
            ->first());

        if ($payment === null) {
            return new GatewayResult($tranId, PaymentStatus::Pending, raw: ['found' => false]);
        }

        try {
            return $this->checkStatus($payment);
        } catch (GatewayException) {
            // Polling (CheckKhqrPayment) keeps asking; nothing changes now.
            return new GatewayResult($tranId, PaymentStatus::Pending, raw: ['error' => 'provider_unreachable']);
        }
    }

    /**
     * Settings › Payments "Test connection": a $0.01 QR that is closed at once.
     *
     * @return string|null null when PayWay accepted the account, else its message
     */
    public static function testConnection(PayWayCredentials $credentials): ?string
    {
        $client = new PayWayClient($credentials);
        $tranId = 'test'.Str::lower(Str::random(12));

        try {
            $json = $client->generateQr([
                'tran_id' => $tranId,
                'amount' => '0.01',
                'purchase_type' => 'purchase',
                'payment_option' => 'abapay_khqr',
                'currency' => 'USD',
                'lifetime' => 3,
                'qr_image_template' => (string) config('payments.gateways.payway.qr_template'),
            ]);

            if (self::code($json) !== '0') {
                return self::message($json);
            }

            $client->closeTransaction($tranId);
        } catch (GatewayException $e) {
            return $e->getMessage();
        }

        return null;
    }

    private function credentials(?int $tenantId): ?PayWayCredentials
    {
        $tenant = $tenantId === null ? null : Tenant::query()->find($tenantId);

        return PayWayCredentials::forTenant($tenant);
    }

    /** USD as dollars with cents ("3.50"); riel as whole riel ("14000"). */
    private static function amount(int $minor, Currency $currency): string
    {
        return $currency === Currency::Khr ? (string) $minor : sprintf('%.2f', $minor / 100);
    }

    private static function minor(float $amount, Currency $currency): int
    {
        return (int) round($currency === Currency::Khr ? $amount : $amount * 100);
    }

    /** @param  array<string, mixed>  $json */
    private static function code(array $json): string
    {
        $code = data_get($json, 'status.code');

        return is_scalar($code) ? (string) $code : '';
    }

    /** @param  array<string, mixed>  $json */
    private static function message(array $json): string
    {
        $message = data_get($json, 'status.message');

        return is_string($message) && $message !== '' ? $message : 'no answer';
    }
}
