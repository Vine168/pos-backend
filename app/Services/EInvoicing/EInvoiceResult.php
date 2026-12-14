<?php

declare(strict_types=1);

namespace App\Services\EInvoicing;

use App\Enums\EInvoiceStatus;

final readonly class EInvoiceResult
{
    public function __construct(
        public EInvoiceStatus $status,
        public ?string $reference = null,
        public ?string $error = null,
    ) {}
}
