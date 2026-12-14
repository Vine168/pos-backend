<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Data\Pos\PaymentInput;
use Illuminate\Foundation\Http\FormRequest;

class RecordPaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return PaymentInput::rules();
    }

    public function toInput(): PaymentInput
    {
        return PaymentInput::fromArray($this->validated());
    }
}
