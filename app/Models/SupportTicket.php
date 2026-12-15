<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\SupportTicketStatus;
use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A shop's request to the platform team.
 *
 * @property SupportTicketStatus $status
 * @property array<string, mixed>|null $meta
 * @property \Illuminate\Support\Carbon|null $solved_at
 */
class SupportTicket extends Model
{
    use BelongsToTenant;

    public const string KIND_PLAN_CHANGE = 'plan_change';

    protected $fillable = ['user_id', 'kind', 'source', 'subject', 'body', 'status', 'meta', 'solved_at'];

    /** @var array<string, mixed> */
    protected $attributes = ['status' => 'open', 'source' => 'app', 'kind' => 'question'];

    protected function casts(): array
    {
        return [
            'status' => SupportTicketStatus::class,
            'meta' => 'array',
            'solved_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
