<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

final class MoveOrderItemsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'item_ids' => ['required', 'array', 'min:1', 'max:200'],
            'item_ids.*' => ['required', 'uuid', 'distinct'],
            'target_order_id' => ['required_without:new_order_id', 'prohibits:new_order_id', 'nullable', 'uuid'],
            'new_order_id' => ['required_without:target_order_id', 'nullable', 'uuid'],
            'table_id' => ['nullable', 'integer'],
            'version' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /** @return list<string> */
    public function itemIds(): array
    {
        /** @var list<string> $ids */
        $ids = array_values((array) $this->validated('item_ids'));

        return $ids;
    }
}
