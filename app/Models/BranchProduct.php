<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Per-branch availability and price override of a product.
 * No row = available at the normal price.
 *
 * @property \Illuminate\Support\Carbon|null $sold_out_until
 */
class BranchProduct extends Model
{
    use BelongsToTenant;

    protected $table = 'branch_product';

    /**
     * Bump the parent's updated_at so delta sync picks the change up.
     *
     * @var list<string>
     */
    protected $touches = ['product'];

    protected $fillable = ['branch_id', 'product_id', 'available', 'sold_out', 'sold_out_until', 'price_usd_cents_override', 'price_khr_override'];

    protected function casts(): array
    {
        return [
            'available' => 'boolean',
            'sold_out' => 'boolean',
            'sold_out_until' => 'datetime',
            'price_usd_cents_override' => 'integer',
            'price_khr_override' => 'integer',
        ];
    }

    /** Marked sold out, and not past the time it ends (ClearSoldOutCommand clears it a little later). */
    public function isSoldOut(): bool
    {
        return $this->sold_out && ($this->sold_out_until === null || $this->sold_out_until->isFuture());
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
