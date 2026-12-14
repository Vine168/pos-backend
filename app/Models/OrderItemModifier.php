<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use App\Models\Concerns\HasTranslations;
use Illuminate\Database\Eloquent\Model;

/**
 * @property array<string, string> $name
 */
class OrderItemModifier extends Model
{
    use BelongsToTenant;
    use HasTranslations;

    /** @var list<string> */
    public array $translatable = ['name'];

    protected $guarded = ['tenant_id'];

    protected function casts(): array
    {
        return ['name' => 'array', 'price_usd_cents' => 'integer'];
    }
}
