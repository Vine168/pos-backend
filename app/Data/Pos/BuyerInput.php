<?php

declare(strict_types=1);

namespace App\Data\Pos;

/** The customer on a tax invoice (B2B). With a VAT TIN the document is a tax invoice, else a receipt. */
final readonly class BuyerInput
{
    public function __construct(
        public string $name,
        public ?string $vatTin = null,
        public ?string $address = null,
        public ?string $phone = null,
    ) {}

    /** @param array<string, mixed>|null $data */
    public static function fromArray(?array $data): ?self
    {
        if ($data === null || trim((string) ($data['name'] ?? '')) === '') {
            return null;
        }

        $clean = fn (string $key): ?string => isset($data[$key]) && trim((string) $data[$key]) !== '' ? trim((string) $data[$key]) : null;

        return new self(trim((string) $data['name']), $clean('vat_tin'), $clean('address'), $clean('phone'));
    }

    /** @return array<string, mixed> */
    public static function rules(): array
    {
        return [
            'buyer' => ['nullable', 'array'],
            'buyer.name' => ['required_with:buyer', 'string', 'max:255'],
            'buyer.vat_tin' => ['nullable', 'string', 'max:32', 'regex:/^[A-Za-z0-9\-]+$/'],
            'buyer.address' => ['nullable', 'string', 'max:500'],
            'buyer.phone' => ['nullable', 'string', 'max:32'],
        ];
    }

    /** @return array<string, string|null> */
    public function toArray(): array
    {
        return ['name' => $this->name, 'vat_tin' => $this->vatTin, 'address' => $this->address, 'phone' => $this->phone];
    }
}
