<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StockUnit;
use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Something the shop keeps in stock: an ingredient (milk, pearls), packaging
 * (cups) or a bought-in item it resells (croissant). Counted in whole base
 * units; recipes take it out when items sell.
 *
 * @property int $id
 * @property array<string, string> $name
 * @property StockUnit $unit
 * @property int|null $unit_cost_usd_cents
 * @property int|null $supplier_id
 * @property int|null $reorder_point
 * @property bool $made_in_house
 * @property bool $active
 * @property int $sort
 * @property-read Supplier|null $supplier
 */
class StockItem extends Model
{
    use BelongsToTenant;
    use HasTranslations;
    use SoftDeletes;

    protected $fillable = ['name', 'unit', 'unit_cost_usd_cents', 'supplier_id', 'reorder_point', 'made_in_house', 'active', 'sort'];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'unit' => StockUnit::class,
            'unit_cost_usd_cents' => 'integer',
            'reorder_point' => 'integer',
            'made_in_house' => 'boolean',
            'active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class)->withTrashed();
    }

    /** @return HasMany<StockItemLevel, $this> */
    public function levels(): HasMany
    {
        return $this->hasMany(StockItemLevel::class);
    }

    public function format(int $qty): string
    {
        return $this->unit->format($qty);
    }

    /** Cost of $qty base units at the last purchase cost. */
    public function cost(int $qty): int
    {
        return $this->unit->cost($qty, $this->unit_cost_usd_cents);
    }
}
