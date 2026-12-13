<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasTranslations;
use Database\Factories\ProductVariantFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A size/option of a product with a price delta (e.g. Large +$0.50).
 *
 * @property array<string, string> $name
 */
class ProductVariant extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ProductVariantFactory> */
    use HasFactory;

    use HasTranslations;
    use SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name'];

    /**
     * Bump the parent's updated_at so delta sync picks the change up.
     *
     * @var list<string>
     */
    protected $touches = ['product'];

    protected $fillable = ['product_id', 'name', 'price_delta_usd_cents', 'price_delta_khr', 'sku', 'barcode', 'sort', 'active'];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'price_delta_usd_cents' => 'integer',
            'price_delta_khr' => 'integer',
            'active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
