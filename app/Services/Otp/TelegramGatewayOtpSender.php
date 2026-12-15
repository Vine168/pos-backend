<?php

declare(strict_types=1);

namespace App\Services\Otp;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Telegram Gateway (core.telegram.org/gateway): Telegram itself delivers the
 * code to the Telegram account of that phone number, from the official
 * "Verification Codes" chat. No bot or chat needs to exist first.
 *
 * The code is ours (OneTimeCodes stores and checks its HMAC); Telegram only
 * delivers it. Costs $0.01 per delivered code, refunded when not delivered
 * within the ttl; free to the account's own number (testing) and for any
 * request that answers an error (e.g. the number has no Telegram).
 */
final readonly class TelegramGatewayOtpSender implements OtpSender
{
    public function supports(OtpChannel $channel): bool
    {
        return $channel === OtpChannel::Telegram && (string) config('pos.otp.telegram_gateway.token') !== '';
    }

    public function send(string $phone, string $code, OtpPurpose $purpose, OtpChannel $channel): void
    {
        if (! $this->supports($channel)) {
            throw new OtpDeliveryFailed('Telegram Gateway is not set up.');
        }

        $body = array_filter([
            'phone_number' => $phone,
            'code' => $code,
            // Telegram accepts 30–3600 seconds.
            'ttl' => max(30, min(3600, (int) config('pos.otp.ttl_minutes') * 60)),
            'sender_username' => (string) config('pos.otp.telegram_gateway.sender'),
            'payload' => $purpose->value,
        ], fn (string|int $value): bool => $value !== '');

        try {
            $response = Http::withToken((string) config('pos.otp.telegram_gateway.token'))
                ->asJson()->acceptJson()->timeout(10)
                ->post('https://gatewayapi.telegram.org/sendVerificationMessage', $body);
        } catch (ConnectionException $e) {
            throw new OtpDeliveryFailed('Telegram Gateway could not be reached.', previous: $e);
        }

        if ($response->json('ok') !== true) {
            $error = (string) ($response->json('error') ?? "HTTP {$response->status()}");
            Log::warning('Telegram Gateway refused a code.', ['error' => $error, 'purpose' => $purpose->value]);

            throw new OtpDeliveryFailed("Telegram Gateway: {$error}");
        }
    }
}
