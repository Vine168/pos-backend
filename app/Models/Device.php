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
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\Date;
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

    /** Minutes without a request after which a device counts as offline (dashboard, BO-Branches). */
    public const int OFFLINE_AFTER_MINUTES = 10;

    public function isOnline(): bool
    {
        return $this->isPaired() && $this->last_seen_at !== null
            && $this->last_seen_at->greaterThanOrEqualTo(Date::now()->subMinutes(self::OFFLINE_AFTER_MINUTES));
    }

    /**
     * What it runs on, from what the app sent when it was paired: the system
     * read from the browser ("Android 13", "iPad", "Windows") and the app version.
     */
    public function hardware(): ?string
    {
        $platform = is_string($this->meta['platform'] ?? null) ? $this->meta['platform'] : '';
        $version = is_string($this->meta['app_version'] ?? null) ? $this->meta['app_version'] : '';

        $system = match (true) {
            (bool) preg_match('/Android (\d+)/', $platform, $m) => 'Android '.$m[1],
            str_contains($platform, 'Android') => 'Android',
            str_contains($platform, 'iPad') => 'iPad',
            str_contains($platform, 'iPhone') => 'iPhone',
            str_contains($platform, 'CrOS') => 'ChromeOS',
            str_contains($platform, 'Windows') => 'Windows',
            str_contains($platform, 'Macintosh') || str_contains($platform, 'Mac OS') => 'Mac',
            str_contains($platform, 'Linux') => 'Linux',
            default => '',
        };

        $parts = array_filter([$system, $version !== '' ? 'v'.ltrim($version, 'v') : '']);

        return $parts === [] ? null : implode(' · ', $parts);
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

    /** @return HasOne<SyncError, $this> */
    public function latestSyncError(): HasOne
    {
        return $this->hasOne(SyncError::class)->latestOfMany();
    }

    /** @return HasMany<SyncError, $this> */
    public function syncErrors(): HasMany
    {
        return $this->hasMany(SyncError::class);
    }
}
