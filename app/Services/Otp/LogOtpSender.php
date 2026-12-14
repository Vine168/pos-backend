<?php

declare(strict_types=1);

namespace App\Services\Otp;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;
use Illuminate\Support\Facades\Log;

/**
 * Development only: writes the code to the application log instead of sending it.
 * Refuses to work in production, so sign-up is closed there until a real sender exists.
 */
final class LogOtpSender implements OtpSender
{
    public function supports(OtpChannel $channel): bool
    {
        return ! app()->isProduction();
    }

    public function send(string $phone, string $code, OtpPurpose $purpose, OtpChannel $channel): void
    {
        if (! $this->supports($channel)) {
            throw new OtpDeliveryFailed('The log OTP sender cannot be used in production.');
        }

        Log::info("One-time code for {$phone} ({$purpose->value}, {$channel->value}): {$code}");
    }
}
