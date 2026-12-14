<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CashMovementType;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CashMovementType $type
 * @property \Illuminate\Support\Carbon $occurred_at
 */
class CashMovement extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $guarded = ['tenant_id'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'amount_usd_cents' => 0,
        'amount_khr' => 0,
    ];

    protected function casts(): array
    {
        return [
            'type' => CashMovementType::class,
            'occurred_at' => 'datetime',
            'amount_usd_cents' => 'integer',
            'amount_khr' => 'integer',
        ];
    }

    /** @return BelongsTo<Shift, $this> */
    public function shift(): BelongsTo
    {
        return $this->belongsTo(Shift::class);
    }

    /** @return BelongsTo<Staff, $this> */
    public function staff(): BelongsTo
    {
        return $this->belongsTo(Staff::class);
    }
}
