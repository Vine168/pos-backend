<?php

declare(strict_types=1);

namespace App\Services\Payments;

/**
 * A gateway that needs per-shop setup (e.g. the shop's own merchant account)
 * before it can take payments for the current tenant.
 */
interface ChecksReadiness
{
    public function isReady(): bool;
}
