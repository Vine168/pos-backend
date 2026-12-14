<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Data\Pos\OrderInput;
use Illuminate\Foundation\Http\FormRequest;

class SaveOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return OrderInput::rules();
    }

    public function toInput(): OrderInput
    {
        return OrderInput::fromArray($this->validated());
    }
}
