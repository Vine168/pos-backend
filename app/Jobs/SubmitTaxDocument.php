<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\EInvoiceStatus;
use App\Models\TaxDocument;
use App\Services\EInvoicing\EInvoiceSubmitter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Sends one tax document to the e-invoicing system, with retries. Runs as the
 * tenant that dispatched it (TenantContext travels with the job).
 */
final class SubmitTaxDocument implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [60, 300, 900, 3600];

    public function __construct(public readonly int $documentId) {}

    public function handle(EInvoiceSubmitter $submitter): void
    {
        $document = TaxDocument::query()->find($this->documentId);

        if ($document === null || ! $submitter->enabled() || ! in_array($document->einvoice_status, [EInvoiceStatus::Pending, EInvoiceStatus::Failed], true)) {
            return;
        }

        $document->increment('einvoice_attempts');
        $result = $submitter->submit($document);

        $document->update([
            'einvoice_status' => $result->status,
            'einvoice_reference' => $result->reference,
            'einvoice_error' => $result->error,
            'einvoice_submitted_at' => Date::now(),
        ]);
    }

    public function failed(?Throwable $e): void
    {
        TaxDocument::query()->whereKey($this->documentId)->update([
            'einvoice_status' => EInvoiceStatus::Failed->value,
            'einvoice_error' => $e !== null ? mb_substr($e->getMessage(), 0, 1000) : null,
        ]);
    }
}
