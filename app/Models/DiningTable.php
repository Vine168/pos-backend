<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OrderStatus;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\DiningTableFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A restaurant table at a branch (restaurant module).
 */
class DiningTable extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<DiningTableFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $fillable = ['branch_id', 'name', 'floor', 'seats', 'sort', 'active'];

    protected function casts(): array
    {
        return [
            'seats' => 'integer',
            'sort' => 'integer',
            'active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasMany<Order, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(Order::class, 'table_id');
    }

    /**
     * Orders still being served at this table (not paid, voided or refunded).
     *
     * @return HasMany<Order, $this>
     */
    public function openOrders(): HasMany
    {
        return $this->orders()->whereIn('status', [OrderStatus::Open, OrderStatus::Sent]);
    }
}
