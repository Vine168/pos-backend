<?php

declare(strict_types=1);

namespace App\Services\Money;

use App\Enums\DiscountType;
use InvalidArgumentException;

/**
 * Order-level discount: a percentage (basis points) or a fixed USD amount (cents).
 */
final readonly class OrderDiscount
{
    public function __construct(public DiscountType $type, public int $value)
    {
        if ($value < 0 || ($type === DiscountType::Percent && $value > 10_000)) {
            throw new InvalidArgumentException('Invalid discount value.');
        }
    }

    public function amountFor(int $subtotalCents): int
    {
        return match ($this->type) {
            DiscountType::Percent => Money::percentage($subtotalCents, $this->value),
            DiscountType::Amount => min($this->value, $subtotalCents),
        };
    }

    /** The discount as basis points of the subtotal (for approval limits). */
    public function basisPointsOf(int $subtotalCents): int
    {
        if ($this->type === DiscountType::Percent) {
            return $this->value;
        }

        return $subtotalCents === 0 ? 0 : Money::divide(Money::multiply($this->amountFor($subtotalCents), 10_000), $subtotalCents);
    }
}
