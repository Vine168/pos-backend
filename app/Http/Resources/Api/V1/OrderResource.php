<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemModifier;
use App\Services\Money\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An order with server-computed totals (USD cents; riel already rounded by the
 * shop's rule). `due_*` is what is left to pay. Send `version` back when
 * updating the order.
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $due = $this->dueUsdCents();

        return [
            'id' => $this->id,
            'number' => $this->number,
            'display_number' => $this->displayNumber(),
            'business_date' => $this->business_date->toDateString(),
            'branch_id' => $this->branch_id,
            'device_id' => $this->device_id,
            'staff_id' => $this->staff_id,
            'shift_id' => $this->shift_id,
            'source' => $this->source->value,
            'type' => $this->type->value,
            'table_id' => $this->table_id,
            'status' => $this->status->value,
            'version' => $this->version,
            'subtotal_usd_cents' => $this->subtotal_usd_cents,
            'discount_usd_cents' => $this->discount_usd_cents,
            'service_usd_cents' => $this->service_usd_cents,
            'tax_usd_cents' => $this->tax_usd_cents,
            'total_usd_cents' => $this->total_usd_cents,
            'total_khr' => $this->total_khr,
            'paid_usd_cents' => $this->paid_usd_cents,
            'refunded_usd_cents' => $this->refunded_usd_cents,
            'due_usd_cents' => $due,
            'due_khr' => $this->khrRounding()->apply(Money::usdCentsToKhr($due, $this->rate())),
            'exchange_rate' => $this->exchange_rate_snapshot,
            'khr_rounding' => ['unit' => $this->khr_rounding_unit, 'mode' => $this->khr_rounding_mode->value],
            'tax_rate_bp' => $this->tax_rate_bp,
            'tax_inclusive' => $this->tax_inclusive,
            'service_charge_bp' => $this->service_charge_bp,
            'discount' => $this->discount_type === null ? null : [
                'type' => $this->discount_type->value,
                'value' => $this->discount_value,
                'reason' => $this->discount_reason,
                'approved_by' => $this->discount_approved_by,
            ],
            'notes' => $this->notes,
            'opened_at' => $this->opened_at->toIso8601ZuluString(),
            'sent_at' => $this->sent_at?->toIso8601ZuluString(),
            'paid_at' => $this->paid_at?->toIso8601ZuluString(),
            'voided_at' => $this->voided_at?->toIso8601ZuluString(),
            'void_reason' => $this->void_reason,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn (OrderItem $item): array => [
                'id' => $item->id,
                'line_no' => $item->line_no,
                'product_id' => $item->product_id,
                'variant_id' => $item->variant_id,
                'name' => $item->name,
                'variant_name' => $item->variant_name,
                'qty' => $item->qty,
                'unit_price_usd_cents' => $item->unit_price_usd_cents,
                'catalog_unit_price_usd_cents' => $item->catalog_unit_price_usd_cents,
                'price_overridden' => $item->price_overridden,
                'modifiers_usd_cents' => $item->modifiers_usd_cents,
                'discount_usd_cents' => $item->discount_usd_cents,
                'total_usd_cents' => $item->total_usd_cents,
                'notes' => $item->notes,
                'kitchen_status' => $item->kitchen_status->value,
                'sent_at' => $item->sent_at?->toIso8601ZuluString(),
                'modifiers' => $item->modifiers->map(fn (OrderItemModifier $m): array => [
                    'modifier_id' => $m->modifier_id,
                    'name' => $m->name,
                    'price_usd_cents' => $m->price_usd_cents,
                ])->values()->all(),
            ])->values()->all()),
            'payments' => PaymentResource::collection($this->whenLoaded('payments')),
            /** Refunds (amount-based), when loaded: GET /orders and GET /orders/{id}. */
            'refunds' => RefundResource::collection($this->whenLoaded('refunds')),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
