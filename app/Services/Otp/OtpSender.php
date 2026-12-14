<?php

declare(strict_types=1);

namespace App\Services\Otp;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;

/**
 * Delivers one-time codes. Real SMS / Telegram providers implement this once the
 * owner chooses one (their official API documentation is needed first).
 */
interface OtpSender
{
    public function supports(OtpChannel $channel): bool;

    /** @throws OtpDeliveryFailed */
    public function send(string $phone, string $code, OtpPurpose $purpose, OtpChannel $channel): void;
}
