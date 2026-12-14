<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasTranslations;
use Database\Factories\ModifierFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * @property array<string, string> $name
 */
class Modifier extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<ModifierFactory> */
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
    protected $touches = ['group'];

    protected $fillable = ['modifier_group_id', 'name', 'price_usd_cents', 'price_khr', 'is_default', 'sort', 'active'];

    protected function casts(): array
    {
        return [
            'name' => 'array',
            'price_usd_cents' => 'integer',
            'price_khr' => 'integer',
            'is_default' => 'boolean',
            'active' => 'boolean',
            'sort' => 'integer',
        ];
    }

    /** @return BelongsTo<ModifierGroup, $this> */
    public function group(): BelongsTo
    {
        return $this->belongsTo(ModifierGroup::class, 'modifier_group_id');
    }
}
