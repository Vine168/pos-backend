<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Data\Pos\RefundInput;
use Illuminate\Foundation\Http\FormRequest;

class RefundOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return RefundInput::rules();
    }

    public function toInput(): RefundInput
    {
        return RefundInput::fromArray($this->validated());
    }
}
