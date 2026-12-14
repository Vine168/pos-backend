<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;

/**
 * Append-only log of everything that happened to a payment (created, provider
 * responses, webhooks, status checks, confirmation...).
 *
 * @property array<string, mixed>|null $payload
 */
class PaymentEvent extends Model
{
    use BelongsToTenant;

    public const UPDATED_AT = null;

    protected $fillable = ['payment_id', 'type', 'payload'];

    protected function casts(): array
    {
        return ['payload' => 'array'];
    }
}
