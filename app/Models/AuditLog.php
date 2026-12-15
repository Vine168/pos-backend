<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Append-only record of sensitive actions (voids, refunds, discounts, price
 * overrides, cash drawer opens, device pairing...). Write through AuditLogger.
 *
 * @property array<string, mixed>|null $data
 */
class AuditLog extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = [
        'branch_id', 'actor_type', 'actor_id', 'action', 'subject_type', 'subject_id',
        'approved_by_staff_id', 'data', 'ip',
    ];

    protected function casts(): array
    {
        return ['data' => 'array'];
    }

    /** @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Tenant, $this> */
    public function tenant(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return MorphTo<Model, $this> */
    public function actor(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }
}
