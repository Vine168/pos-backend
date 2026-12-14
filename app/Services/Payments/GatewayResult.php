<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Enums\Currency;
use App\Enums\PaymentStatus;

/**
 * What a provider says about a payment.
 */
final readonly class GatewayResult
{
    /**
     * @param  int|null  $amount  minor units the provider reports as paid, when it does
     * @param  array<string, mixed>  $raw
     */
    public function __construct(
        public string $providerRef,
        public PaymentStatus $status,
        public ?int $amount = null,
        public ?Currency $currency = null,
        public array $raw = [],
    ) {}
}
