<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\CashMovement;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CashMovement
 */
class CashMovementResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'shift_id' => $this->shift_id,
            'staff_id' => $this->staff_id,
            'type' => $this->type->value,
            'amount_usd_cents' => $this->amount_usd_cents,
            'amount_khr' => $this->amount_khr,
            'reason' => $this->reason,
            'occurred_at' => $this->occurred_at->toIso8601ZuluString(),
        ];
    }
}
