<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A payment towards an order. Only the server confirms payments: cash at the
 * counter, KHQR/card only after the provider confirms (webhook or status check).
 *
 * @property PaymentMethod $method
 * @property PaymentStatus $status
 * @property \Illuminate\Support\Carbon|null $expires_at
 * @property \Illuminate\Support\Carbon|null $confirmed_at
 * @property \Illuminate\Support\Carbon|null $failed_at
 */
class Payment extends Model
{
    use BelongsToTenant;
    use HasUuids;

    protected $guarded = ['tenant_id'];

    protected $hidden = ['qr_payload'];

    /** @var array<string, mixed> */
    protected $attributes = [
        'status' => 'pending',
        'amount_khr' => 0,
        'tendered_usd_cents' => 0,
        'tendered_khr' => 0,
        'change_usd_cents' => 0,
        'change_khr' => 0,
        'rounding_khr' => 0,
        'currency' => 'usd',
    ];

    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'status' => PaymentStatus::class,
            'expires_at' => 'datetime',
            'confirmed_at' => 'datetime',
            'failed_at' => 'datetime',
            'amount_usd_cents' => 'integer',
            'amount_khr' => 'integer',
            'tendered_usd_cents' => 'integer',
            'tendered_khr' => 'integer',
            'change_usd_cents' => 'integer',
            'change_khr' => 'integer',
            'rounding_khr' => 'integer',
            'exchange_rate_snapshot' => 'integer',
        ];
    }

    public function isConfirmed(): bool
    {
        return $this->status === PaymentStatus::Confirmed;
    }

    public function isFinal(): bool
    {
        return $this->status !== PaymentStatus::Pending;
    }

    /** @return BelongsTo<Order, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** @return HasMany<PaymentEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(PaymentEvent::class)->orderBy('id');
    }
}
