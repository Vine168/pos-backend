<?php

declare(strict_types=1);

namespace App\Services\Money;

final readonly class OrderTotals
{
    /**
     * @param  list<int>  $lineGrossCents  (unit + modifiers) × qty per line
     * @param  list<int>  $lineDiscountCents  share of the order discount per line
     */
    public function __construct(
        public int $subtotalCents,
        public int $discountCents,
        public int $serviceCents,
        public int $taxCents,
        public int $totalCents,
        public int $totalKhr,
        public array $lineGrossCents,
        public array $lineDiscountCents,
    ) {}

    /** @return list<int> */
    public function lineTotalsCents(): array
    {
        return array_map(
            fn (int $gross, int $discount): int => $gross - $discount,
            $this->lineGrossCents,
            $this->lineDiscountCents,
        );
    }
}
