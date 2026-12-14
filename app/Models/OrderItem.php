<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\KitchenStatus;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property array<string, string> $name
 * @property array<string, string>|null $variant_name
 * @property KitchenStatus $kitchen_status
 * @property \Illuminate\Support\Carbon|null $sent_at
 * @property \Illuminate\Support\Carbon|null $kitchen_updated_at
 */
class OrderItem extends Model
{
    use BelongsToTenant;
    use HasTranslations;
    use HasUuids;

    /** @var list<string> */
    public array $translatable = ['name', 'variant_name'];

    protected $guarded = ['tenant_id'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'price_overridden' => false,
        'modifiers_usd_cents' => 0,
        'discount_usd_cents' => 0,
        'kitchen_status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'variant_name' => 'array',
            'kitchen_status' => KitchenStatus::class,
            'qty' => 'integer',
            'unit_price_usd_cents' => 'integer',
            'catalog_unit_price_usd_cents' => 'integer',
            'price_overridden' => 'boolean',
            'modifiers_usd_cents' => 'integer',
            'discount_usd_cents' => 'integer',
            'total_usd_cents' => 'integer',
            'line_no' => 'integer',
            'sent_at' => 'datetime',
            'kitchen_updated_at' => 'datetime',
        ];
    }

    /** Sent to the kitchen and not given up on (it is being, or has been, made). */
    public function isWithKitchen(): bool
    {
        return in_array($this->kitchen_status, KitchenStatus::withKitchen(), true);
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /** @return HasMany<OrderItemModifier, $this> */
    public function modifiers(): HasMany
    {
        return $this->hasMany(OrderItemModifier::class);
    }
}
