<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Branch
 */
class BranchResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'address' => $this->address,
            'phone' => $this->phone,
            'business_day_cutoff' => substr((string) $this->business_day_cutoff, 0, 5),
            'timezone' => $this->effectiveTimezone(),
            'receipt_header' => $this->receipt_header,
            'receipt_footer' => $this->receipt_footer,
        ];
    }
}
