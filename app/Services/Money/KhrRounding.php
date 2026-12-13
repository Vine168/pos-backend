<?php

declare(strict_types=1);

namespace App\Services\Money;

use App\Enums\RoundingMode;
use InvalidArgumentException;

/**
 * A shop's riel rounding rule: round to the nearest `unit` riel (100, 500 or
 * 1,000 per the design spec) using `mode`. Used for KHR display and cash change.
 */
final readonly class KhrRounding
{
    public const array ALLOWED_UNITS = [1, 100, 500, 1000];

    public function __construct(
        public int $unit = 100,
        public RoundingMode $mode = RoundingMode::HalfUp,
    ) {
        if (! in_array($unit, self::ALLOWED_UNITS, true)) {
            throw new InvalidArgumentException('KHR rounding unit must be one of: '.implode(', ', self::ALLOWED_UNITS).'.');
        }
    }

    public static function default(): self
    {
        return new self;
    }

    public function apply(int $riel): int
    {
        return Money::roundToUnit($riel, $this->unit, $this->mode);
    }
}
