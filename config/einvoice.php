<?php

declare(strict_types=1);

use App\Services\EInvoicing\NullEInvoiceSubmitter;

return [
    // Which App\Services\EInvoicing\EInvoiceSubmitter sends tax documents. Only "none"
    // exists until a CamInvoice integration is built from the GDT's official docs.
    // (Not "null": env() turns that word into PHP null.) Empty or unset means "none".
    'driver' => env('EINVOICE_DRIVER') ?: 'none',

    'drivers' => [
        'none' => NullEInvoiceSubmitter::class,
    ],
];
