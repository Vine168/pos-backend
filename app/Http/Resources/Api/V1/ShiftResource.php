<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Shift;
use App\Services\Pos\ShiftCash;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A cash drawer shift. While open, `expected_cash_*` is computed live; once
 * closed it is the stored figure, with the counted cash and the difference.
 * `cash_summary` breaks the drawer down (cash sales, refunds, cash in / out,
 * other payment methods, orders paid) for the close-shift screen.
 *
 * @mixin Shift
 */
class ShiftResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $summary = ShiftCash::summary($this->resource);
        $expected = $this->isOpen()
            ? ShiftCash::expectedFrom($this->resource, $summary)
            : ['usd_cents' => $this->expected_cash_usd_cents, 'khr' => $this->expected_cash_khr];

        return [
            'id' => $this->id,
            'branch_id' => $this->branch_id,
            'device_id' => $this->device_id,
            'opened_by' => $this->opened_by,
            'closed_by' => $this->closed_by,
            'business_date' => $this->business_date->toDateString(),
            'status' => $this->isOpen() ? 'open' : 'closed',
            'opening_cash_usd_cents' => $this->opening_cash_usd_cents,
            'opening_cash_khr' => $this->opening_cash_khr,
            'expected_cash_usd_cents' => $expected['usd_cents'],
            'expected_cash_khr' => $expected['khr'],
            'counted_cash_usd_cents' => $this->counted_cash_usd_cents,
            'counted_cash_khr' => $this->counted_cash_khr,
            'variance_usd_cents' => $this->variance_usd_cents,
            'variance_khr' => $this->variance_khr,
            'variance_total_usd_cents' => $this->variance_total_usd_cents,
            'exchange_rate' => $this->exchange_rate_snapshot,
            'variance_note' => $this->variance_note,
            'cash_summary' => $summary,
            'opened_at' => $this->opened_at->toIso8601ZuluString(),
            'closed_at' => $this->closed_at?->toIso8601ZuluString(),
        ];
    }
}
