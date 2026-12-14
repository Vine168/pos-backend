<?php

declare(strict_types=1);

namespace App\Services\Money;

use InvalidArgumentException;

final readonly class OrderLine
{
    public function __construct(
        public int $unitPriceCents,
        public int $modifiersCents,
        public int $qty,
    ) {
        if ($qty < 1) {
            throw new InvalidArgumentException('Quantity must be at least 1.');
        }
    }

    public function grossCents(): int
    {
        return Money::multiply(Money::add($this->unitPriceCents, $this->modifiersCents), $this->qty);
    }
}
