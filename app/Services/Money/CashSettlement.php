<?php

declare(strict_types=1);

namespace App\Services\Money;

final readonly class CashSettlement
{
    public function __construct(
        public bool $settlesInFull,
        public int $appliedUsdCents,   // value credited to the order
        public int $keptUsdCents,      // USD notes kept in the drawer (tendered − given back)
        public int $keptKhr,           // riel kept in the drawer
        public int $changeUsdCents,    // USD notes given back
        public int $changeKhr,         // riel given back
        public int $roundingKhr,       // riel gained (+) or lost (−) versus the exact amount
        public int $shortUsdCents,     // still owed (partial payment)
        public int $shortKhr,
    ) {}
}
