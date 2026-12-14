<?php

declare(strict_types=1);

namespace App\Http\Requests\Api\V1;

use App\Data\Pos\BuyerInput;
use Illuminate\Foundation\Http\FormRequest;

class IssueTaxDocumentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return BuyerInput::rules();
    }

    public function buyer(): ?BuyerInput
    {
        $buyer = $this->validated('buyer');

        return BuyerInput::fromArray(is_array($buyer) ? $buyer : null);
    }
}
