<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EInvoiceStatus;
use App\Enums\TaxDocumentType;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * An issued receipt, tax invoice or credit note: immutable (only the e-invoicing
 * submission state changes) and numbered without gaps per shop and type.
 *
 * @property TaxDocumentType $type
 * @property EInvoiceStatus $einvoice_status
 * @property array<string, mixed> $seller
 * @property array<string, mixed>|null $buyer
 * @property list<array<string, mixed>> $lines
 * @property \Illuminate\Support\Carbon $issued_at
 */
class TaxDocument extends Model
{
    use BelongsToTenant;

    /** Columns that may change after issue (submission to the tax authority). */
    public const array MUTABLE = ['einvoice_status', 'einvoice_reference', 'einvoice_submitted_at', 'einvoice_error', 'einvoice_attempts', 'updated_at'];

    protected $guarded = ['tenant_id'];

    /** @var array<string, mixed> */
    protected $attributes = ['einvoice_status' => 'none', 'einvoice_attempts' => 0];

    protected function casts(): array
    {
        return [
            'type' => TaxDocumentType::class,
            'einvoice_status' => EInvoiceStatus::class,
            'seller' => 'array',
            'buyer' => 'array',
            'lines' => 'array',
            'issued_at' => 'datetime',
            'einvoice_submitted_at' => 'datetime',
            'sequence' => 'integer',
            'subtotal_usd_cents' => 'integer',
            'discount_usd_cents' => 'integer',
            'service_usd_cents' => 'integer',
            'tax_usd_cents' => 'integer',
            'total_usd_cents' => 'integer',
            'total_khr' => 'integer',
            'exchange_rate' => 'integer',
            'tax_rate_bp' => 'integer',
            'tax_inclusive' => 'boolean',
            'einvoice_attempts' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (TaxDocument $document): void {
            if (array_diff(array_keys($document->getDirty()), self::MUTABLE) !== []) {
                throw new LogicException('An issued tax document cannot be changed; issue a credit note instead.');
            }
        });

        static::deleting(function (): void {
            throw new LogicException('An issued tax document cannot be deleted.');
        });
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<TaxDocument, $this> */
    public function original(): BelongsTo
    {
        return $this->belongsTo(TaxDocument::class, 'original_id');
    }
}
