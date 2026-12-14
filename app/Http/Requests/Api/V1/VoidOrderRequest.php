<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Data\Pos\ApprovalInput;
use Illuminate\Foundation\Http\FormRequest;

class VoidOrderRequest extends FormRequest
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
            'reason' => ['required', 'string', 'max:255'],
            ...ApprovalInput::rules(),
        ];
    }

    public function approval(): ?ApprovalInput
    {
        $approval = $this->validated('approval');

        return ApprovalInput::fromArray(is_array($approval) ? $approval : null);
    }
}
