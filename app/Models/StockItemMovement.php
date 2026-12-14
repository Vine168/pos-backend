<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StockItemMovementType;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change to a stock item at a branch. Written only by InventoryLedger;
 * never edited.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $stock_item_id
 * @property StockItemMovementType $type
 * @property int $qty_change
 * @property int $qty_after
 * @property int $value_usd_cents
 * @property int|null $stock_adjustment_id
 * @property int|null $purchase_order_id
 * @property string|null $order_id
 * @property string|null $order_item_id
 * @property int|null $user_id
 * @property int|null $staff_id
 * @property \Illuminate\Support\Carbon $created_at
 * @property-read StockItem $stockItem
 */
class StockItemMovement extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'tenant_id'];

    protected function casts(): array
    {
        return [
            'type' => StockItemMovementType::class,
            'qty_change' => 'integer',
            'qty_after' => 'integer',
            'value_usd_cents' => 'integer',
        ];
    }

    /** @return BelongsTo<StockItem, $this> */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class)->withTrashed();
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
