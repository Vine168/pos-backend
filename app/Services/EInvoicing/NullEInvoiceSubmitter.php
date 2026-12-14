<?php

declare(strict_types=1);

namespace App\Services\EInvoicing;

use App\Models\TaxDocument;
use LogicException;

/** No e-invoicing connection: documents are only kept locally. */
final class NullEInvoiceSubmitter implements EInvoiceSubmitter
{
    public function enabled(): bool
    {
        return false;
    }

    public function submit(TaxDocument $document): EInvoiceResult
    {
        throw new LogicException('E-invoicing is not configured (EINVOICE_DRIVER=none).');
    }
}
