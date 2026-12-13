<?php

declare(strict_types=1);

namespace App\Services\Money;

use InvalidArgumentException;

/**
 * USD → KHR exchange rate as a whole number of riel per US dollar (e.g. 4100).
 * Stored per tenant and snapshotted on every order.
 */
final readonly class ExchangeRate
{
    public function __construct(public int $khrPerUsd)
    {
        if ($khrPerUsd <= 0) {
            throw new InvalidArgumentException('Exchange rate must be a positive number of riel per USD.');
        }
    }

    public static function of(int $khrPerUsd): self
    {
        return new self($khrPerUsd);
    }
}
