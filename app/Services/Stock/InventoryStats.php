<?php

declare(strict_types=1);

namespace App\Services\Stock;

use App\Enums\PurchaseOrderStatus;
use App\Enums\StockItemMovementType;
use App\Models\PurchaseOrder;
use App\Models\StockItemLevel;
use App\Models\StockItemMovement;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Date;

/**
 * The numbers on BO-Inventory for one branch: what is low, what expires soon,
 * what the stock is worth, open purchase orders, and how long each item lasts
 * at the last 14 days' rate of sales.
 */
final class InventoryStats
{
    public const int USAGE_DAYS = 14;

    public const int EXPIRY_DAYS = 3;

    /** @var array<int, float>|null item => base units sold a day */
    private ?array $usage = null;

    public function __construct(public readonly int $branchId) {}

    /** @return Collection<int, StockItemLevel> */
    public function levels(): Collection
    {
        return StockItemLevel::query()
            ->where('branch_id', $this->branchId)
            ->whereHas('stockItem', fn ($q) => $q->where('active', true))
            ->with('stockItem')
            ->get();
    }

    /** @return Collection<int, StockItemLevel> */
    public function low(): Collection
    {
        return $this->levels()->filter(fn (StockItemLevel $l): bool => $l->isLow())->values();
    }

    /** @return Collection<int, StockItemLevel> */
    public function expiring(): Collection
    {
        $until = CarbonImmutable::today()->addDays(self::EXPIRY_DAYS);

        return $this->levels()
            ->filter(fn (StockItemLevel $l): bool => $l->qty > 0 && $l->expires_on !== null && $l->expires_on->lessThanOrEqualTo($until))
            ->sortBy('expires_on')
            ->values();
    }

    /** What is on hand is worth at last purchase cost (negative stock counts as none). */
    public function value(): int
    {
        return (int) $this->levels()->sum(fn (StockItemLevel $l): int => $l->stockItem->cost(max(0, $l->qty)));
    }

    /** @return Collection<int, PurchaseOrder> */
    public function openOrders(): Collection
    {
        return PurchaseOrder::query()
            ->where('branch_id', $this->branchId)
            ->whereIn('status', [PurchaseOrderStatus::Draft, PurchaseOrderStatus::Sent])
            ->orderByRaw('expected_on nulls last')
            ->orderBy('number')
            ->get();
    }

    public function lastCount(): ?StockItemLevel
    {
        return StockItemLevel::query()
            ->where('branch_id', $this->branchId)
            ->whereNotNull('counted_at')
            ->with('counter')
            ->latest('counted_at')
            ->first();
    }

    /** Days the stock on hand lasts at the recent rate of sales, or null with no sales. */
    public function lastsDays(StockItemLevel|int $levelOrQty, int $stockItemId): ?float
    {
        $perDay = $this->usage()[$stockItemId] ?? 0.0;
        $qty = $levelOrQty instanceof StockItemLevel ? $levelOrQty->qty : $levelOrQty;

        if ($perDay <= 0) {
            return null;
        }

        return max(0.0, $qty / $perDay);
    }

    /** @return array<int, float> */
    public function usage(): array
    {
        return $this->usage ??= StockItemMovement::query()
            ->where('branch_id', $this->branchId)
            ->where('type', StockItemMovementType::Sale)
            ->where('created_at', '>=', Date::now()->subDays(self::USAGE_DAYS))
            ->toBase()
            ->selectRaw('stock_item_id, -sum(qty_change) as used')
            ->groupBy('stock_item_id')
            ->pluck('used', 'stock_item_id')
            ->map(fn (mixed $used): float => (float) $used / self::USAGE_DAYS)
            ->all();
    }
}
