<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

class BootstrapRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            /** Return only changes after this time (use `server_time` from the previous bootstrap). */
            'updated_since' => ['nullable', 'date'],
        ];
    }

    public function since(): ?CarbonImmutable
    {
        $value = $this->validated('updated_since');

        return is_string($value) ? CarbonImmutable::parse($value)->utc() : null;
    }
}
