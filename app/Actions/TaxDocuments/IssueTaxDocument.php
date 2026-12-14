<?php

declare(strict_types=1);

namespace App\Actions\TaxDocuments;

use App\Data\Pos\BuyerInput;
use App\Enums\EInvoiceStatus;
use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Enums\TaxDocumentType;
use App\Exceptions\ApiException;
use App\Jobs\SubmitTaxDocument;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemModifier;
use App\Models\Refund;
use App\Models\Staff;
use App\Models\TaxDocument;
use App\Models\Tenant;
use App\Models\User;
use App\Services\EInvoicing\EInvoiceSubmitter;
use App\Services\Money\Money;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Issues the tax documents of a sale: a receipt, or a tax invoice when the
 * buyer gives a VAT TIN (the shop must have its own VAT TIN), once per order;
 * and a credit note for each refund of an order that has one. Numbers have no
 * gaps (per shop and type, taken inside the transaction). Everything shown on
 * the document is snapshotted. Documents go to e-invoicing when it is enabled.
 */
final readonly class IssueTaxDocument
{
    private const array PREFIX = ['receipt' => 'RCT', 'invoice' => 'INV', 'credit_note' => 'CN'];

    public function __construct(private EInvoiceSubmitter $submitter) {}

    public function forOrder(Order $order, ?BuyerInput $buyer, ?Staff $staff = null, ?User $user = null): TaxDocument
    {
        return DB::transaction(function () use ($order, $buyer, $staff, $user): TaxDocument {
            /** @var Order $order */
            $order = Order::query()->with(['items.modifiers', 'branch.tenant'])->lockForUpdate()->findOrFail($order->id);
            $type = $buyer?->vatTin !== null ? TaxDocumentType::Invoice : TaxDocumentType::Receipt;

            $existing = TaxDocument::query()->where('order_id', $order->id)->whereIn('type', [TaxDocumentType::Receipt, TaxDocumentType::Invoice])->first();

            if ($existing !== null) {
                return $existing->type === $type
                    ? $existing
                    : throw new ApiException(ErrorCode::TaxDocumentExists, replace: ['type' => $existing->type->label()]);
            }

            if (! in_array($order->status, [OrderStatus::Paid, OrderStatus::Refunded], true)) {
                throw new ApiException(ErrorCode::OrderNotPaid);
            }

            $tenant = $order->branch->tenant;

            if ($type === TaxDocumentType::Invoice && ! $this->hasTaxIdentity($tenant)) {
                throw new ApiException(ErrorCode::TaxIdentityMissing);
            }

            return $this->create($order, $type, [
                'buyer' => $buyer?->toArray(),
                'lines' => $order->items->map(fn (OrderItem $item): array => [
                    'name' => $item->name,
                    'variant_name' => $item->variant_name,
                    'options' => $item->modifiers->map(fn (OrderItemModifier $m): array => $m->name)->values()->all(),
                    'qty' => $item->qty,
                    'unit_price_usd_cents' => Money::add($item->unit_price_usd_cents, $item->modifiers_usd_cents),
                    'discount_usd_cents' => $item->discount_usd_cents,
                    'total_usd_cents' => $item->total_usd_cents,
                ])->values()->all(),
                'subtotal_usd_cents' => $order->subtotal_usd_cents,
                'discount_usd_cents' => $order->discount_usd_cents,
                'service_usd_cents' => $order->service_usd_cents,
                'tax_usd_cents' => $order->tax_usd_cents,
                'total_usd_cents' => $order->total_usd_cents,
                'total_khr' => $order->total_khr,
                'issued_by_staff_id' => $staff?->id,
                'issued_by_user_id' => $user?->id,
            ]);
        });
    }

    /** Credit note for a refund, when the order has a receipt or tax invoice (inside the refund's transaction). */
    public function creditNoteFor(Refund $refund, Order $order, ?Staff $staff = null): ?TaxDocument
    {
        $original = TaxDocument::query()->where('order_id', $order->id)->whereIn('type', [TaxDocumentType::Receipt, TaxDocumentType::Invoice])->first();

        if ($original === null) {
            return null;
        }

        $order->loadMissing('branch.tenant');
        $amount = $refund->amount_usd_cents;
        // The VAT share of the refund, in the same proportion as on the order.
        $tax = $order->total_usd_cents > 0 ? Money::divide(Money::multiply($amount, $order->tax_usd_cents), $order->total_usd_cents) : 0;

        return $this->create($order, TaxDocumentType::CreditNote, [
            'refund_id' => $refund->id,
            'original_id' => $original->id,
            'buyer' => $original->buyer,
            'lines' => [[
                'name' => ['en' => 'Refund', 'km' => 'ការសងប្រាក់វិញ'],
                'variant_name' => null,
                'options' => [],
                'reason' => $refund->reason,
                'qty' => 1,
                'unit_price_usd_cents' => $amount,
                'discount_usd_cents' => 0,
                'total_usd_cents' => $amount,
            ]],
            'subtotal_usd_cents' => $order->tax_inclusive ? $amount : $amount - $tax,
            'discount_usd_cents' => 0,
            'service_usd_cents' => 0,
            'tax_usd_cents' => $tax,
            'total_usd_cents' => $amount,
            'total_khr' => $order->khrRounding()->apply(Money::usdCentsToKhr($amount, $order->rate())),
            'issued_by_staff_id' => $staff?->id,
        ]);
    }

    public function hasTaxIdentity(Tenant $tenant): bool
    {
        return filled($tenant->vat_tin) && is_array($tenant->legal_name) && array_filter($tenant->legal_name) !== [];
    }

    /** @param array<string, mixed> $attributes */
    private function create(Order $order, TaxDocumentType $type, array $attributes): TaxDocument
    {
        $tenant = $order->branch->tenant;
        $sequence = $this->nextNumber($tenant->id, $type);

        $document = TaxDocument::query()->create([
            ...$attributes,
            'branch_id' => $order->branch_id,
            'order_id' => $order->id,
            'type' => $type,
            'sequence' => $sequence,
            'number' => sprintf('%s-%06d', self::PREFIX[$type->value], $sequence),
            'issued_at' => Date::now(),
            'seller' => [
                'legal_name' => is_array($tenant->legal_name) && array_filter($tenant->legal_name) !== [] ? $tenant->legal_name : ['en' => $tenant->name],
                'vat_tin' => $tenant->vat_tin,
                'address' => $tenant->tax_address,
                'branch' => ['id' => $order->branch_id, 'name' => $order->branch->name, 'address' => $order->branch->address],
            ],
            'exchange_rate' => $order->exchange_rate_snapshot,
            'tax_rate_bp' => $order->tax_rate_bp,
            'tax_inclusive' => $order->tax_inclusive,
            'einvoice_status' => $this->submitter->enabled() ? EInvoiceStatus::Pending : EInvoiceStatus::None,
        ]);

        if ($this->submitter->enabled()) {
            SubmitTaxDocument::dispatch($document->id)->afterCommit();
        }

        return $document;
    }

    private function nextNumber(int $tenantId, TaxDocumentType $type): int
    {
        $row = DB::selectOne(
            'insert into tax_document_sequences (tenant_id, type, last_number) values (?, ?, 1)
             on conflict (tenant_id, type) do update set last_number = tax_document_sequences.last_number + 1
             returning last_number',
            [$tenantId, $type->value],
        );

        return (int) $row->last_number;
    }
}
