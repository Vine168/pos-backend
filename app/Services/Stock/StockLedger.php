<?php

declare(strict_types=1);

namespace App\Services\Stock;

use App\Enums\StockMovementType;
use App\Exceptions\TenantMismatchException;
use App\Models\Branch;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * The only way stock changes: locks the level row, applies the change and
 * writes the movement with the quantity after it, in one transaction.
 */
final readonly class StockLedger
{
    public function __construct(private TenantContext $tenancy) {}

    /**
     * @param  array{unit_cost_usd_cents?: int|null, note?: string|null, order_id?: string|null, order_item_id?: string|null, user_id?: int|null, staff_id?: int|null}  $details
     */
    public function move(int $branchId, int $productId, ?int $variantId, int $change, StockMovementType $type, array $details = []): StockMovement
    {
        return DB::transaction(function () use ($branchId, $productId, $variantId, $change, $type, $details): StockMovement {
            $level = $this->lockLevel($branchId, $productId, $variantId);
            $level->qty += $change;
            $level->save();

            return StockMovement::query()->create([
                'branch_id' => $branchId,
                'product_id' => $productId,
                'variant_id' => $variantId,
                'type' => $type,
                'qty_change' => $change,
                'qty_after' => $level->qty,
                ...$details,
            ]);
        });
    }

    /**
     * Sets the quantity to what was counted (stocktake); the movement records the difference.
     *
     * @param  array{note?: string|null, user_id?: int|null, staff_id?: int|null}  $details
     */
    public function count(int $branchId, int $productId, ?int $variantId, int $counted, array $details = []): StockMovement
    {
        return DB::transaction(function () use ($branchId, $productId, $variantId, $counted, $details): StockMovement {
            $level = $this->lockLevel($branchId, $productId, $variantId);

            return $this->move($branchId, $productId, $variantId, $counted - $level->qty, StockMovementType::Count, $details);
        });
    }

    /** The level row, created at 0 if missing, locked until the transaction ends. */
    public function lockLevel(int $branchId, int $productId, ?int $variantId): StockLevel
    {
        // The insert below is raw SQL (not tenant-scoped): make sure the ids are this tenant's.
        $owned = Branch::query()->whereKey($branchId)->exists()
            && Product::query()->withTrashed()->whereKey($productId)->exists()
            && ($variantId === null || ProductVariant::query()->withTrashed()->whereKey($variantId)->where('product_id', $productId)->exists());

        if (! $owned) {
            throw new TenantMismatchException;
        }

        DB::statement(
            'insert into stock_levels (tenant_id, branch_id, product_id, variant_id, qty, created_at, updated_at)
             values (?, ?, ?, ?, 0, now(), now())
             on conflict (branch_id, product_id, (coalesce(variant_id, 0))) do nothing',
            [$this->tenancy->idOrFail(), $branchId, $productId, $variantId],
        );

        return StockLevel::query()
            ->where('branch_id', $branchId)
            ->where('product_id', $productId)
            ->when($variantId === null, fn ($q) => $q->whereNull('variant_id'), fn ($q) => $q->where('variant_id', $variantId))
            ->lockForUpdate()
            ->firstOrFail();
    }
}
