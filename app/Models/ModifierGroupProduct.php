<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\Pivot;

/**
 * Pivot product ↔ modifier group. A model (not a bare pivot) so tenant_id is
 * filled and checked like any other tenant-owned row.
 */
class ModifierGroupProduct extends Pivot
{
    use BelongsToTenant;

    public $incrementing = true;

    protected $table = 'modifier_group_product';

    protected $fillable = ['product_id', 'modifier_group_id', 'sort'];

    /**
     * Bump the product's updated_at so delta sync picks the change up.
     *
     * @var list<string>
     */
    protected $touches = ['product'];

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
