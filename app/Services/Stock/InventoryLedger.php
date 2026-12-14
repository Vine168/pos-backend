<?php

declare(strict_types=1);

namespace App\Services\Stock;

use App\Enums\StockItemMovementType;
use App\Exceptions\TenantMismatchException;
use App\Models\Branch;
use App\Models\StockItem;
use App\Models\StockItemLevel;
use App\Models\StockItemMovement;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The only way stock items (ingredient inventory) change: locks the branch's
 * level row, applies the change and writes the movement with its value at the
 * item's last purchase cost.
 */
final readonly class InventoryLedger
{
    public function __construct(private TenantContext $tenancy) {}

    /**
     * @param  array{stock_adjustment_id?: int|null, purchase_order_id?: int|null, order_id?: string|null, order_item_id?: string|null, user_id?: int|null, staff_id?: int|null}  $details
     */
    public function move(int $branchId, StockItem $item, int $change, StockItemMovementType $type, array $details = []): StockItemMovement
    {
        return DB::transaction(function () use ($branchId, $item, $change, $type, $details): StockItemMovement {
            $level = $this->lockLevel($branchId, $item->id);
            $level->qty += $change;

            if ($type === StockItemMovementType::Count) {
                $level->counted_at = Date::now();
                $level->counted_by = $details['user_id'] ?? null;
            }

            $level->save();

            return StockItemMovement::query()->create([
                'branch_id' => $branchId,
                'stock_item_id' => $item->id,
                'type' => $type,
                'qty_change' => $change,
                'qty_after' => $level->qty,
                'value_usd_cents' => $item->cost($change),
                ...$details,
            ]);
        });
    }

    /**
     * Sets the quantity to what was counted; the movement records the difference.
     *
     * @param  array{stock_adjustment_id?: int|null, user_id?: int|null}  $details
     */
    public function count(int $branchId, StockItem $item, int $counted, array $details = []): StockItemMovement
    {
        return DB::transaction(function () use ($branchId, $item, $counted, $details): StockItemMovement {
            $level = $this->lockLevel($branchId, $item->id);

            return $this->move($branchId, $item, $counted - $level->qty, StockItemMovementType::Count, $details);
        });
    }

    /** The level row, created at 0 if missing, locked until the transaction ends. */
    public function lockLevel(int $branchId, int $stockItemId): StockItemLevel
    {
        // The insert below is raw SQL (not tenant-scoped): make sure the ids are this tenant's.
        if (! Branch::query()->whereKey($branchId)->exists() || ! StockItem::query()->withTrashed()->whereKey($stockItemId)->exists()) {
            throw new TenantMismatchException;
        }

        DB::statement(
            'insert into stock_item_levels (tenant_id, branch_id, stock_item_id, qty, created_at, updated_at)
             values (?, ?, ?, 0, now(), now())
             on conflict (branch_id, stock_item_id) do nothing',
            [$this->tenancy->idOrFail(), $branchId, $stockItemId],
        );

        return StockItemLevel::query()
            ->where('branch_id', $branchId)
            ->where('stock_item_id', $stockItemId)
            ->lockForUpdate()
            ->firstOrFail();
    }
}
