<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\Money\CashTender;
use App\Services\Money\ExchangeRate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A payment. `amount_usd_cents` is what it credits to the order. For cash,
 * `change_*` is what to hand back; `mixed_change` suggests the same change as
 * whole dollars + riel (fewer notes), when that is possible.
 *
 * @mixin Payment
 */
class PaymentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $order = $this->relationLoaded('order') ? $this->order : null;
        $mixed = $order !== null && $this->change_khr > 0
            ? CashTender::mixedChange($this->change_khr, ExchangeRate::of($this->exchange_rate_snapshot), $order->khrRounding())
            : null;

        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'shift_id' => $this->shift_id,
            'method' => $this->method->value,
            'status' => $this->status->value,
            'amount_usd_cents' => $this->amount_usd_cents,
            'amount_khr' => $this->amount_khr,
            'tendered_usd_cents' => $this->tendered_usd_cents,
            'tendered_khr' => $this->tendered_khr,
            'change_usd_cents' => $this->change_usd_cents,
            'change_khr' => $this->change_khr,
            'rounding_khr' => $this->rounding_khr,
            'mixed_change' => $mixed !== null && $mixed['usd_cents'] > 0 ? $mixed : null,
            'exchange_rate' => $this->exchange_rate_snapshot,
            'currency' => $this->currency,
            'provider' => $this->provider,
            /** KHQR: the string to render as a QR code while the payment is pending. */
            'qr_payload' => $this->status === PaymentStatus::Pending ? $this->qr_payload : null,
            'expires_at' => $this->expires_at?->toIso8601ZuluString(),
            'confirmed_at' => $this->confirmed_at?->toIso8601ZuluString(),
            'failed_at' => $this->failed_at?->toIso8601ZuluString(),
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
