<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Enums\DeviceType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeviceSetupRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'setup_token' => ['required', 'string', 'size:48'],
            'branch_id' => ['required', 'integer'],
            'type' => ['required', Rule::enum(DeviceType::class)],
            /** Shown on reports and the sync log, e.g. "Register 1". */
            'name' => ['required', 'string', 'max:64'],
            'app_version' => ['nullable', 'string', 'max:32'],
            'platform' => ['nullable', 'string', 'max:64'],
        ];
    }
}
