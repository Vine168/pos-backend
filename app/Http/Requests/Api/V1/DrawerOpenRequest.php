<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class DrawerOpenRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Why the drawer was opened without a sale (e.g. "change for customer"). */
            'reason' => ['required', 'string', 'max:255'],
        ];
    }
}
