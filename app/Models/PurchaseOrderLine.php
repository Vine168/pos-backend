<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property int $id
 * @property int $purchase_order_id
 * @property int $stock_item_id
 * @property int $qty
 * @property int $unit_cost_usd_cents
 * @property int $line_total_usd_cents
 * @property int|null $received_qty
 * @property int $sort
 * @property-read StockItem $stockItem
 */
class PurchaseOrderLine extends Model
{
    use BelongsToTenant;

    public $timestamps = false;

    protected $fillable = ['stock_item_id', 'qty', 'unit_cost_usd_cents', 'line_total_usd_cents', 'received_qty', 'sort'];

    protected function casts(): array
    {
        return ['qty' => 'integer', 'unit_cost_usd_cents' => 'integer', 'line_total_usd_cents' => 'integer', 'received_qty' => 'integer'];
    }

    /** @return BelongsTo<StockItem, $this> */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class)->withTrashed();
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }
}
