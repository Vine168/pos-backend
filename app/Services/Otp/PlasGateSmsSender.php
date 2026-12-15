<?php

declare(strict_types=1);

namespace App\Services\Otp;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * SMS through PlasGate, the Cambodian gateway licensed with Smart, Cellcard,
 * Metfone, qb and CooTel. PlasGate REST API (cloud.plasgate.com › Support ›
 * REST): POST /rest/send?private_key=…, header X-Secret, JSON {sender
 * (registered sender ID, max 11), to (digits, no "+"), content}; 200 requests
 * a minute. Accepted: 200 {"queue_id": "…", "message_count": 1}; refused:
 * 4xx {"message": {field: reason}}.
 *
 * The code is wrapped in PlasGate's #ma# mask: the phone shows it, PlasGate's
 * transaction report shows ****** instead.
 */
final readonly class PlasGateSmsSender implements OtpSender
{
    public function supports(OtpChannel $channel): bool
    {
        return $channel === OtpChannel::Sms
            && (string) config('pos.otp.plasgate.private_key') !== ''
            && (string) config('pos.otp.plasgate.secret') !== ''
            && (string) config('pos.otp.plasgate.sender') !== '';
    }

    public function send(string $phone, string $code, OtpPurpose $purpose, OtpChannel $channel): void
    {
        if (! $this->supports($channel)) {
            throw new OtpDeliveryFailed('PlasGate is not set up.');
        }

        $url = rtrim((string) config('pos.otp.plasgate.base_url'), '/').'/rest/send?'.http_build_query(['private_key' => (string) config('pos.otp.plasgate.private_key')]);

        try {
            $response = Http::withHeaders(['X-Secret' => (string) config('pos.otp.plasgate.secret')])
                ->asJson()->acceptJson()->timeout(10)
                ->post($url, [
                    'sender' => (string) config('pos.otp.plasgate.sender'),
                    'to' => ltrim($phone, '+'),
                    'content' => __('onboarding.otp.sms_text', ['code' => '#ma#'.$code.'#ma#', 'minutes' => (int) config('pos.otp.ttl_minutes')]),
                ]);
        } catch (ConnectionException $e) {
            throw new OtpDeliveryFailed('PlasGate could not be reached.', previous: $e);
        }

        if (! $response->successful()) {
            $reason = json_encode($response->json('message') ?? $response->status());
            Log::warning('PlasGate refused an SMS.', ['status' => $response->status(), 'reason' => $reason, 'purpose' => $purpose->value]);

            throw new OtpDeliveryFailed("PlasGate: {$reason}");
        }
    }
}
