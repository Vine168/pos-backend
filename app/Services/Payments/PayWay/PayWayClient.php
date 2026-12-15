<?php

declare(strict_types=1);

namespace App\Services\Payments\PayWay;

use App\Services\Payments\GatewayException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * The few ABA PayWay endpoints the POS uses, from developer.payway.com.kh:
 * Generate QR, Check transaction and Close transaction. Every request is
 * signed with base64(HMAC-SHA512(fields in the documented order, API key)).
 */
final readonly class PayWayClient
{
    /** Field order of the Generate QR hash, from the PayWay docs. */
    private const array QR_HASH_FIELDS = [
        'req_time', 'merchant_id', 'tran_id', 'amount', 'items', 'first_name', 'last_name', 'email', 'phone',
        'purchase_type', 'payment_option', 'callback_url', 'return_deeplink', 'currency', 'custom_fields',
        'return_params', 'payout', 'lifetime', 'qr_image_template', 'credit_narration', 'debit_narration',
    ];

    public function __construct(private PayWayCredentials $credentials) {}

    /**
     * @param  array<string, string|int>  $fields  tran_id, amount, currency, lifetime, callback_url…
     * @return array<string, mixed>
     */
    public function generateQr(array $fields): array
    {
        $fields = ['req_time' => self::now(), 'merchant_id' => $this->credentials->merchantId] + $fields;
        $hashInput = implode('', array_map(fn (string $key): string => (string) ($fields[$key] ?? ''), self::QR_HASH_FIELDS));

        $body = array_filter($fields, fn (string|int $value): bool => $value !== '');
        $body['hash'] = self::hash($hashInput, $this->credentials->apiKey);

        return $this->post('api/payment-gateway/v1/payments/generate-qr', $body);
    }

    /** @return array<string, mixed> */
    public function checkTransaction(string $tranId): array
    {
        return $this->post('api/payment-gateway/v1/payments/check-transaction-2', $this->signedTran($tranId));
    }

    /** @return array<string, mixed> */
    public function closeTransaction(string $tranId): array
    {
        return $this->post('api/payment-gateway/v1/payments/close-transaction', $this->signedTran($tranId));
    }

    public static function hash(string $data, string $apiKey): string
    {
        return base64_encode(hash_hmac('sha512', $data, $apiKey, true));
    }

    /** @return array{req_time: string, merchant_id: string, tran_id: string, hash: string} */
    private function signedTran(string $tranId): array
    {
        $now = self::now();

        return [
            'req_time' => $now,
            'merchant_id' => $this->credentials->merchantId,
            'tran_id' => $tranId,
            'hash' => self::hash($now.$this->credentials->merchantId.$tranId, $this->credentials->apiKey),
        ];
    }

    /**
     * PayWay answers refusals (e.g. 403 "currency not allowed") with a JSON
     * status, so those bodies are returned; only unreadable answers throw.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    private function post(string $path, array $body): array
    {
        $url = rtrim((string) config('payments.gateways.payway.base_url'), '/').'/'.$path;

        try {
            $response = Http::asJson()->acceptJson()->timeout(15)->post($url, $body);
        } catch (ConnectionException $e) {
            throw new GatewayException('PayWay could not be reached.', previous: $e);
        }

        $json = $response->json();

        if (! is_array($json)) {
            throw new GatewayException("PayWay answered HTTP {$response->status()} without JSON.");
        }

        /** @var array<string, mixed> $json */
        return $json;
    }

    /** PayWay wants the request time in UTC, YYYYmmddHHiiss. */
    private static function now(): string
    {
        return gmdate('YmdHis');
    }
}
