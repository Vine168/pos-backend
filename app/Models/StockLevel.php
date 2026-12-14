<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Units in stock of a product (or variant) at a branch. Change it only through
 * App\Services\Stock\StockLedger, which writes the matching movement.
 */
class StockLevel extends Model
{
    use BelongsToTenant;

    protected $fillable = ['low_stock_threshold'];

    /** @var array<string, mixed> */
    protected $attributes = ['qty' => 0];

    protected function casts(): array
    {
        return ['qty' => 'integer', 'low_stock_threshold' => 'integer'];
    }

    public function isLow(): bool
    {
        return $this->low_stock_threshold !== null && $this->qty <= $this->low_stock_threshold;
    }

    /** @param Builder<StockLevel> $query */
    public function scopeLow(Builder $query): void
    {
        $query->whereNotNull('low_stock_threshold')->whereColumn('qty', '<=', 'low_stock_threshold');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return BelongsTo<ProductVariant, $this> */
    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class)->withTrashed();
    }
}
