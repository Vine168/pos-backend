<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Data\Pos\OrderItemInput;
use App\Enums\KitchenStatus;
use App\Services\Money\OrderLine;

/**
 * An order line with its server-side prices and name snapshots.
 *
 * @internal used by SaveOrder
 */
final readonly class PricedLine
{
    /**
     * @param  array<string, string>  $name
     * @param  array<string, string>|null  $variantName
     * @param  list<array{modifier_id: int|null, name: array<string, string>, price_usd_cents: int}>  $modifiers
     */
    public function __construct(
        public OrderItemInput $input,
        public array $name,
        public ?array $variantName,
        public int $unitPriceCents,
        public int $catalogUnitPriceCents,
        public bool $priceOverridden,
        public ?int $priceOverrideApprovedBy,
        public bool $newOverride,
        public int $modifiersCents,
        public array $modifiers,
        public KitchenStatus $kitchenStatus,
    ) {}

    public function toOrderLine(): OrderLine
    {
        return new OrderLine($this->unitPriceCents, $this->modifiersCents, $this->input->qty);
    }
}
