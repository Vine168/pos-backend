<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\TaxDocument;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An issued receipt, tax invoice or credit note, with everything needed to print it.
 *
 * @mixin TaxDocument
 */
class TaxDocumentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'type' => $this->type->value,
            'number' => $this->number,
            'order_id' => $this->order_id,
            'refund_id' => $this->refund_id,
            'original_id' => $this->original_id,
            'issued_at' => $this->issued_at->toIso8601ZuluString(),
            'seller' => $this->seller,
            'buyer' => $this->buyer,
            'lines' => $this->lines,
            'subtotal_usd_cents' => $this->subtotal_usd_cents,
            'discount_usd_cents' => $this->discount_usd_cents,
            'service_usd_cents' => $this->service_usd_cents,
            'tax_usd_cents' => $this->tax_usd_cents,
            'total_usd_cents' => $this->total_usd_cents,
            'total_khr' => $this->total_khr,
            'exchange_rate' => $this->exchange_rate,
            'tax_rate_bp' => $this->tax_rate_bp,
            'tax_inclusive' => $this->tax_inclusive,
            'einvoice' => [
                'status' => $this->einvoice_status->value,
                'reference' => $this->einvoice_reference,
            ],
        ];
    }
}
