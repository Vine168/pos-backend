<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasTranslations;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property array<string, string> $name
 * @property array<string, string>|null $description
 */
class Product extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ProductFactory> */
    use HasFactory;

    use HasTranslations;
    use SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name', 'description'];

    protected $fillable = [
        'category_id', 'name', 'description', 'sku', 'barcode', 'price_usd_cents', 'price_khr',
        'image_path', 'track_stock', 'active', 'show_on_qr_menu', 'send_to_kitchen', 'show_on_customer_display', 'sort',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'description' => 'array',
            'price_usd_cents' => 'integer',
            'price_khr' => 'integer',
            'track_stock' => 'boolean',
            'active' => 'boolean',
            'show_on_qr_menu' => 'boolean',
            'send_to_kitchen' => 'boolean',
            'show_on_customer_display' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('sort');
    }

    /** @return BelongsToMany<ModifierGroup, $this, ModifierGroupProduct> */
    public function modifierGroups(): BelongsToMany
    {
        return $this->belongsToMany(ModifierGroup::class)
            ->using(ModifierGroupProduct::class)
            ->withPivot(['id', 'tenant_id', 'sort'])
            ->withTimestamps()
            ->orderByPivot('sort');
    }

    /** @return HasMany<BranchProduct, $this> */
    public function branchSettings(): HasMany
    {
        return $this->hasMany(BranchProduct::class);
    }

    /** @return HasMany<RecipeLine, $this> */
    public function recipeLines(): HasMany
    {
        return $this->hasMany(RecipeLine::class)->orderBy('sort')->orderBy('id');
    }
}
