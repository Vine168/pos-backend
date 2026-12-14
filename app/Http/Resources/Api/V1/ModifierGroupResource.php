<?php

declare(strict_types=1);

namespace App\Http\Resources\Api\V1;

use App\Models\Modifier;
use App\Models\ModifierGroup;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ModifierGroup
 */
class ModifierGroupResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'min_select' => $this->min_select,
            'max_select' => $this->max_select,
            'required' => $this->required,
            'sort' => $this->sort,
            'modifiers' => $this->modifiers->map(fn (Modifier $m): array => [
                'id' => $m->id,
                'name' => $m->name,
                'price_usd_cents' => $m->price_usd_cents,
                'price_khr' => $m->price_khr,
                'is_default' => $m->is_default,
                'sort' => $m->sort,
                'active' => $m->active,
            ])->values()->all(),
            'updated_at' => $this->updated_at?->toIso8601ZuluString(),
        ];
    }
}
