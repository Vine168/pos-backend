<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Staff;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public staff profile for the device's sign-in screen. Never includes the PIN hash.
 *
 * @mixin Staff
 */
class StaffResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'role' => $this->role->value,
            'active' => $this->active,
        ];
    }
}
