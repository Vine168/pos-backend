<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How much of a stock item one sold item uses (BO-Product-Edit "Recipe").
 * Lines for a size apply to that size; lines with no size apply when the
 * size has none of its own.
 *
 * @property int $id
 * @property int $product_id
 * @property int|null $variant_id
 * @property int $stock_item_id
 * @property int $qty
 * @property int $sort
 * @property-read StockItem $stockItem
 */
class RecipeLine extends Model
{
    use BelongsToTenant;

    protected $fillable = ['product_id', 'variant_id', 'stock_item_id', 'qty', 'sort'];

    protected function casts(): array
    {
        return ['qty' => 'integer', 'sort' => 'integer'];
    }

    /** @return BelongsTo<StockItem, $this> */
    public function stockItem(): BelongsTo
    {
        return $this->belongsTo(StockItem::class)->withTrashed();
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class);
    }
}
