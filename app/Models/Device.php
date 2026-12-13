<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DeviceType;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\DeviceFactory;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Laravel\Sanctum\HasApiTokens;

/**
 * A paired POS / kitchen / customer-display device. Authenticates to the API
 * with its own Sanctum token (one per device, revocable from /office).
 *
 * @property DeviceType $type
 * @property \Illuminate\Support\Carbon|null $pairing_code_expires_at
 * @property \Illuminate\Support\Carbon|null $paired_at
 * @property \Illuminate\Support\Carbon|null $last_seen_at
 * @property \Illuminate\Support\Carbon|null $revoked_at
 * @property array<string, mixed>|null $meta
 */
class Device extends Model implements AuthenticatableContract
{
    use Authenticatable;
    use BelongsToTenant;

    /** @use HasApiTokens<PersonalAccessToken> */
    use HasApiTokens;

    /** @use HasFactory<DeviceFactory> */
    use HasFactory;

    protected $fillable = ['branch_id', 'name', 'type', 'meta'];

    protected $hidden = ['pairing_code_hash', 'remember_token'];

    protected function casts(): array
    {
        return [
            'type' => DeviceType::class,
            'pairing_code_expires_at' => 'datetime',
            'paired_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'revoked_at' => 'datetime',
            'meta' => 'array',
        ];
    }

    public function getRememberTokenName(): string
    {
        return ''; // devices never use "remember me"
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function isPaired(): bool
    {
        return $this->paired_at !== null && ! $this->isRevoked();
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /** @return HasMany<StaffSession, $this> */
    public function staffSessions(): HasMany
    {
        return $this->hasMany(StaffSession::class);
    }
}
