<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Enums\Currency;
use Carbon\CarbonImmutable;

final readonly class KhqrRequest
{
    /**
     * @param  int  $amount  minor units of $currency: USD cents or whole riel
     */
    public function __construct(
        public string $paymentId,
        public int $amount,
        public Currency $currency,
        public CarbonImmutable $expiresAt,
        public string $merchantName,
        public string $billNumber,
    ) {}
}
