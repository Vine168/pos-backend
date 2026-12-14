<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasTranslations;
use Database\Factories\ModifierGroupFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A set of choices (Sugar %, Ice, Toppings) with min/max selections.
 *
 * @property array<string, string> $name
 */
class ModifierGroup extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ModifierGroupFactory> */
    use HasFactory;

    use HasTranslations;
    use SoftDeletes;

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $fillable = ['name', 'min_select', 'max_select', 'required', 'sort'];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'min_select' => 'integer',
            'max_select' => 'integer',
            'required' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** @return HasMany<Modifier, $this> */
    public function modifiers(): HasMany
    {
        return $this->hasMany(Modifier::class)->orderBy('sort')->orderBy('id')->chaperone('group');
    }

    /** @return BelongsToMany<Product, $this, ModifierGroupProduct> */
    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class)
            ->using(ModifierGroupProduct::class)
            ->withPivot(['id', 'tenant_id', 'sort'])
            ->withTimestamps();
    }
}
