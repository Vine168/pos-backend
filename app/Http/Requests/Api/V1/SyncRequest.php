<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Actions\Sync\RunSyncBatch;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SyncRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Queued operations, oldest first (max 100). Each `data` is the body of the matching online endpoint. */
            'operations' => ['required', 'array', 'min:1', 'max:100'],
            'operations.*.op' => ['required', 'string', Rule::in(RunSyncBatch::OPERATIONS)],
            /** For order.void, payment.create, refund.create. */
            'operations.*.order_id' => ['nullable', 'string'],
            /** For shift.close, cash_movement.create. */
            'operations.*.shift_id' => ['nullable', 'string'],
            'operations.*.data' => ['nullable', 'array'],
        ];
    }

    /** @return list<array{op: string, order_id?: string|null, shift_id?: string|null, data?: array<string, mixed>|null}> */
    public function operations(): array
    {
        /** @var list<array{op: string, order_id?: string|null, shift_id?: string|null, data?: array<string, mixed>|null}> $operations */
        $operations = array_values($this->validated('operations'));

        return $operations;
    }
}
