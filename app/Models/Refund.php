<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property PaymentMethod $method
 */
class Refund extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $guarded = ['tenant_id'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'method' => 'cash',
        'amount_khr' => 0,
    ];

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'amount_usd_cents' => 'integer',
            'amount_khr' => 'integer',
        ];
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return BelongsTo<Staff, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(Staff::class, 'approved_by');
    }
}
