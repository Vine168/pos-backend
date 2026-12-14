<?php

declare(strict_types=1);

namespace App\Services\Auth;

use RuntimeException;

final class LoginFailed extends RuntimeException
{
    public function __construct(public readonly bool $locked, public readonly int $attemptsLeft, public readonly int $retryAfterSeconds = 0)
    {
        parent::__construct($locked ? 'locked' : 'wrong');
    }
}
