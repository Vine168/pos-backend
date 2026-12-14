<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stock item on hand at a branch, in base units. Change the quantity only
 * through App\Services\Stock\InventoryLedger, which writes the movement.
 *
 * @property int $id
 * @property int $branch_id
 * @property int $stock_item_id
 * @property int $qty
 * @property int|null $reorder_point
 * @property \Illuminate\Support\Carbon|null $expires_on
 * @property \Illuminate\Support\Carbon|null $counted_at
 * @property int|null $counted_by
 * @property-read StockItem $stockItem
 * @property-read Branch $branch
 * @property-read User|null $counter
 */
class StockItemLevel extends Model
{
    use BelongsToTenant;

    protected $fillable = ['reorder_point', 'expires_on'];

    /** @var array<string, mixed> */
    protected $attributes = ['qty' => 0];

    protected function casts(): array
    {
        return [
            'qty' => 'integer',
            'reorder_point' => 'integer',
            'expires_on' => 'date',
            'counted_at' => 'datetime',
        ];
    }

    /** The branch's reorder point, else the item's. */
    public function reorderAt(): ?int
    {
        return $this->reorder_point ?? $this->stockItem->reorder_point;
    }

    public function isLow(): bool
    {
        $at = $this->reorderAt();

        return $at !== null && $this->qty <= $at;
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

    /** @return BelongsTo<User, $this> */
    public function counter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'counted_by');
    }
}
