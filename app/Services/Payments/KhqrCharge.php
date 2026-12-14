<?php

declare(strict_types=1);

namespace App\Services\Payments;

use Carbon\CarbonImmutable;

final readonly class KhqrCharge
{
    /**
     * @param  array<string, mixed>  $raw  provider response, kept in payment_events
     */
    public function __construct(
        public string $providerRef,
        public string $qrPayload,
        public ?CarbonImmutable $expiresAt,
        public array $raw = [],
    ) {}
}
