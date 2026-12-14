<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Refund;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Refund
 */
class RefundResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'shift_id' => $this->shift_id,
            'staff_id' => $this->staff_id,
            'approved_by' => $this->approved_by,
            'method' => $this->method->value,
            'amount_usd_cents' => $this->amount_usd_cents,
            /** Riel handed back (0 = refunded in dollars). */
            'amount_khr' => $this->amount_khr,
            'reason' => $this->reason,
            'created_at' => $this->created_at?->toIso8601ZuluString(),
        ];
    }
}
