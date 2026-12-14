<?php

declare(strict_types=1);

namespace App\Data\Pos;

final readonly class OrderItemInput
{
    /**
     * @param  list<int>  $modifierIds
     */
    public function __construct(
        public string $id,
        public int $productId,
        public ?int $variantId,
        public int $qty,
        public ?int $unitPriceUsdCents,
        public bool $priceOverride,
        public array $modifierIds,
        public ?string $notes,
    ) {}

    /** @param  array<string, mixed>  $data */
    public static function fromArray(array $data): self
    {
        $modifierIds = is_array($data['modifier_ids'] ?? null) ? $data['modifier_ids'] : [];

        return new self(
            id: strtolower((string) $data['id']),
            productId: (int) $data['product_id'],
            variantId: isset($data['variant_id']) ? (int) $data['variant_id'] : null,
            qty: (int) $data['qty'],
            unitPriceUsdCents: isset($data['unit_price_usd_cents']) ? (int) $data['unit_price_usd_cents'] : null,
            priceOverride: (bool) ($data['price_override'] ?? false),
            modifierIds: array_values(array_map(intval(...), $modifierIds)),
            notes: isset($data['notes']) ? (string) $data['notes'] : null,
        );
    }

    /** @return list<int> sorted, for comparing selections */
    public function sortedModifierIds(): array
    {
        $ids = $this->modifierIds;
        sort($ids);

        return $ids;
    }
}
