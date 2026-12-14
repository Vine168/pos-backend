<?php

declare(strict_types=1);

namespace App\Services\Otp;

use RuntimeException;

/** Why a code was not sent or not accepted; `reason` is a key under `onboarding.otp.*`. */
final class OtpException extends RuntimeException
{
    public function __construct(public readonly string $reason, public readonly int $retryAfterSeconds = 0)
    {
        parent::__construct($reason);
    }
}
