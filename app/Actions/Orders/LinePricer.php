<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Data\Pos\OrderItemInput;
use App\Enums\ErrorCode;
use App\Enums\KitchenStatus;
use App\Exceptions\ApiException;
use App\Models\ExchangeRate;
use App\Models\Modifier;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Database\Eloquent\Collection;

/**
 * Prices order lines from the catalog, for one branch: product (or branch)
 * price + variant delta, options checked against the product's groups. Used by
 * the POS (SaveOrder) and the QR menu (PlaceQrOrder), so both charge the same.
 * Client prices are never trusted: a different price is refused unless it is a
 * POS price override (never on the QR menu).
 */
final readonly class LinePricer
{
    /**
     * @param  list<OrderItemInput>  $items
     * @param  (Closure(int, OrderItemInput): ?PricedLine)|null  $kept  a line already priced (kept as is), or null
     * @param  bool  $qrMenu  only products shown on the QR menu; no price overrides
     * @return list<PricedLine>
     */
    public function price(int $branchId, array $items, ?Closure $kept = null, bool $qrMenu = false): array
    {
        $productIds = array_values(array_unique(array_map(fn (OrderItemInput $i): int => $i->productId, $items)));
        $modifierIds = array_values(array_unique(array_merge([], ...array_map(fn (OrderItemInput $i): array => $i->modifierIds, $items))));

        /** @var Collection<int, Product> $products */
        $products = Product::query()
            ->with(['variants', 'modifierGroups', 'branchSettings' => fn ($q) => $q->where('branch_id', $branchId)])
            ->whereIn('id', $productIds)
            ->get()
            ->keyBy('id');

        /** @var Collection<int, Modifier> $modifiers */
        $modifiers = Modifier::query()->whereIn('id', $modifierIds)->get()->keyBy('id');

        $lines = [];

        foreach ($items as $index => $item) {
            $line = $kept !== null ? $kept($index, $item) : null;
            $lines[] = $line ?? $this->priceNewLine($index, $item, $products->get($item->productId), $modifiers, $qrMenu);
        }

        return $lines;
    }

    /** The rate in effect when the order was opened (offline orders keep their rate). */
    public static function rateAt(CarbonImmutable $moment): int
    {
        $rate = ExchangeRate::query()->where('effective_from', '<=', $moment)->latestFirst()->first()
            ?? ExchangeRate::query()->orderBy('effective_from')->orderBy('id')->first()
            ?? throw new ApiException(ErrorCode::ExchangeRateNotSet);

        return $rate->usd_to_khr;
    }

    /**
     * @param  Collection<int, Modifier>  $modifiers
     */
    private function priceNewLine(int $index, OrderItemInput $item, ?Product $product, Collection $modifiers, bool $qrMenu): PricedLine
    {
        $unavailable = fn (): ApiException => new ApiException(ErrorCode::ProductUnavailable, errors: [
            "items.{$index}.product_id" => [__('errors.product_unavailable')],
        ]);

        if ($product === null || ! $product->active || ($qrMenu && ! $product->show_on_qr_menu)) {
            throw $unavailable();
        }

        $setting = $product->branchSettings->first();

        if ($setting !== null && (! $setting->available || ($qrMenu && $setting->isSoldOut()))) {
            throw $unavailable();
        }

        $variant = null;

        if ($item->variantId !== null) {
            $variant = $product->variants->firstWhere('id', $item->variantId);

            if ($variant === null || ! $variant->active) {
                throw $unavailable();
            }
        }

        $catalogPrice = ($setting->price_usd_cents_override ?? $product->price_usd_cents) + ($variant->price_delta_usd_cents ?? 0);
        [$modifiersCents, $modifierSnapshots] = $this->priceModifiers($index, $item, $product, $modifiers);

        $unitPrice = $catalogPrice;
        $override = false;

        if ($item->unitPriceUsdCents !== null && $item->unitPriceUsdCents !== $catalogPrice) {
            if (! $item->priceOverride || $qrMenu) {
                throw new ApiException(ErrorCode::PriceMismatch, errors: [
                    "items.{$index}.unit_price_usd_cents" => [__('errors.price_mismatch')],
                ]);
            }

            $unitPrice = $item->unitPriceUsdCents;
            $override = true;
        }

        return new PricedLine(
            input: $item,
            name: $product->name,
            variantName: $variant?->name,
            unitPriceCents: $unitPrice,
            catalogUnitPriceCents: $catalogPrice,
            priceOverridden: $override,
            priceOverrideApprovedBy: null,
            newOverride: $override,
            modifiersCents: $modifiersCents,
            modifiers: $modifierSnapshots,
            kitchenStatus: KitchenStatus::Pending,
        );
    }

    /**
     * Checks the chosen options against the product's modifier groups (offered,
     * active, min/max per group) and prices them at the current catalog price.
     *
     * @param  Collection<int, Modifier>  $modifiers
     * @return array{0: int, 1: list<array{modifier_id: int|null, name: array<string, string>, price_usd_cents: int}>}
     */
    private function priceModifiers(int $index, OrderItemInput $item, Product $product, Collection $modifiers): array
    {
        $invalid = fn (): ApiException => new ApiException(ErrorCode::InvalidModifiers, errors: [
            "items.{$index}.modifier_ids" => [__('errors.invalid_modifiers')],
        ]);

        $groups = $product->modifierGroups->keyBy('id');
        $counts = [];
        $total = 0;
        $snapshots = [];

        foreach ($item->modifierIds as $id) {
            $modifier = $modifiers->get($id);

            if ($modifier === null || ! $modifier->active || ! $groups->has($modifier->modifier_group_id)) {
                throw $invalid();
            }

            $counts[$modifier->modifier_group_id] = ($counts[$modifier->modifier_group_id] ?? 0) + 1;
            $total += $modifier->price_usd_cents;
            $snapshots[] = ['modifier_id' => $modifier->id, 'name' => $modifier->name, 'price_usd_cents' => $modifier->price_usd_cents];
        }

        foreach ($groups as $group) {
            $count = $counts[$group->id] ?? 0;
            $min = max($group->min_select, $group->required ? 1 : 0);

            if ($count < $min || ($group->max_select > 0 && $count > $group->max_select)) {
                throw $invalid();
            }
        }

        return [$total, $snapshots];
    }
}
