<?php

declare(strict_types=1);

namespace App\Services\EInvoicing;

use App\Models\TaxDocument;

/**
 * Sends issued tax documents to the e-invoicing system (Cambodia: CamInvoice).
 *
 * Only a null implementation exists: the real one must be written from the
 * GDT's official CamInvoice documentation and credentials (formats, signing,
 * endpoints and statuses are NOT guessed here). Select it with EINVOICE_DRIVER
 * (default "none").
 */
interface EInvoiceSubmitter
{
    /** False: documents are kept (status "none") and nothing is sent. */
    public function enabled(): bool;

    /**
     * Submits one document. Throw to have the job retry; return a result for a
     * definite answer (submitted / accepted / rejected).
     */
    public function submit(TaxDocument $document): EInvoiceResult;
}
