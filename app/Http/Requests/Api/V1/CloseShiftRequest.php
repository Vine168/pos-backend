<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class CloseShiftRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return self::rulesFor();
    }

    /** @return array<string, mixed> */
    public static function rulesFor(): array
    {
        return [
            /** US dollars counted in the drawer (cents). */
            'counted_cash_usd_cents' => ['required', 'integer', 'min:0', 'max:100000000'],
            /** Riel counted in the drawer. */
            'counted_cash_khr' => ['required', 'integer', 'min:0', 'max:4000000000'],
            /** Required when the counted cash differs from the expected cash by more than $1. */
            'variance_note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
