<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Data\Pos\OrderItemInput;
use App\Enums\KitchenStatus;
use App\Services\Money\OrderLine;

/**
 * An order line with its server-side prices and name snapshots.
 *
 * @internal used by SaveOrder, PlaceQrOrder and LinePricer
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

    /**
     * Columns of the order_items row (kitchen status and override approver are the caller's).
     *
     * @return array<string, mixed>
     */
    public function itemAttributes(int $lineNo, int $discountCents, int $totalCents): array
    {
        return [
            'id' => $this->input->id,
            'product_id' => $this->input->productId,
            'variant_id' => $this->input->variantId,
            'name' => $this->name,
            'variant_name' => $this->variantName,
            'qty' => $this->input->qty,
            'unit_price_usd_cents' => $this->unitPriceCents,
            'catalog_unit_price_usd_cents' => $this->catalogUnitPriceCents,
            'price_overridden' => $this->priceOverridden,
            'modifiers_usd_cents' => $this->modifiersCents,
            'discount_usd_cents' => $discountCents,
            'total_usd_cents' => $totalCents,
            'notes' => $this->input->notes,
            'line_no' => $lineNo,
        ];
    }

    public function toOrderLine(): OrderLine
    {
        return new OrderLine($this->unitPriceCents, $this->modifiersCents, $this->input->qty);
    }
}
