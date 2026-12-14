<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\KitchenStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateKitchenStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Order line ids (all lines of an order to bump the whole ticket). */
            'item_ids' => ['required', 'array', 'min:1', 'max:100'],
            'item_ids.*' => ['required', 'uuid', 'distinct'],
            'status' => ['required', Rule::enum(KitchenStatus::class)->only(KitchenStatus::withKitchen())],
        ];
    }

    /** @return list<string> */
    public function itemIds(): array
    {
        /** @var list<string> $ids */
        $ids = array_values(array_map(strtolower(...), $this->validated('item_ids')));

        return $ids;
    }

    public function status(): KitchenStatus
    {
        return KitchenStatus::from($this->validated('status'));
    }
}
