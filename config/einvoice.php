<?php

declare(strict_types=1);

use App\Services\EInvoicing\NullEInvoiceSubmitter;

return [
    // Which App\Services\EInvoicing\EInvoiceSubmitter sends tax documents. Only "null"
    // exists until a CamInvoice integration is built from the GDT's official docs.
    'driver' => env('EINVOICE_DRIVER', 'null'),

    'drivers' => [
        'null' => NullEInvoiceSubmitter::class,
    ],
];
