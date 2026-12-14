<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\StaffRole;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\StaffFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Hash;

/**
 * Someone who works on a POS device and signs in with a PIN.
 * branch_id null = may work at every branch of the tenant.
 *
 * @property StaffRole $role
 * @property \Illuminate\Support\Carbon|null $locked_until
 */
class Staff extends Model
{
    use BelongsToTenant;

    /** @use HasFactory<StaffFactory> */
    use HasFactory;

    use SoftDeletes;

    protected $table = 'staff';

    protected $fillable = ['branch_id', 'name', 'role', 'active', 'pin'];

    protected $hidden = ['pin_hash'];

    protected function casts(): array
    {
        return [
            'role' => StaffRole::class,
            'active' => 'boolean',
            'locked_until' => 'datetime',
            'failed_pin_attempts' => 'integer',
        ];
    }

    /**
     * Write-only virtual attribute: setting `pin` stores its hash; reading it is always null.
     *
     * @return Attribute<null, string|null>
     */
    protected function pin(): Attribute
    {
        return Attribute::make(
            get: fn (): null => null,
            set: fn (?string $value): array => $value === null || $value === '' ? [] : ['pin_hash' => Hash::make($value)],
        );
    }

    public function setPin(string $pin): static
    {
        $this->pin_hash = Hash::make($pin);

        return $this;
    }

    public function checkPin(string $pin): bool
    {
        return Hash::check($pin, $this->pin_hash);
    }

    /**
     * Counts a wrong PIN; locks the staff member after `pos.pin_max_attempts`.
     * Call outside any transaction that may roll back, or the count is lost.
     */
    public function registerFailedPin(): void
    {
        $attempts = $this->failed_pin_attempts + 1;
        $lock = $attempts >= (int) config('pos.pin_max_attempts');

        $this->forceFill([
            'failed_pin_attempts' => $lock ? 0 : $attempts,
            'locked_until' => $lock ? Date::now()->addMinutes((int) config('pos.pin_lock_minutes')) : $this->locked_until,
        ])->save();
    }

    public function clearFailedPins(): void
    {
        if ($this->failed_pin_attempts !== 0 || $this->locked_until !== null) {
            $this->forceFill(['failed_pin_attempts' => 0, 'locked_until' => null])->save();
        }
    }

    public function isManager(): bool
    {
        return $this->role === StaffRole::Manager;
    }

    /** @return HasMany<StaffSession, $this> */
    public function sessions(): HasMany
    {
        return $this->hasMany(StaffSession::class);
    }

    public function isLocked(): bool
    {
        return $this->locked_until !== null && $this->locked_until->isFuture();
    }

    public function worksAt(Branch|int $branch): bool
    {
        $branchId = $branch instanceof Branch ? $branch->id : $branch;

        return $this->branch_id === null || $this->branch_id === $branchId;
    }

    /**
     * @param  Builder<Staff>  $query
     */
    public function scopeForBranch(Builder $query, int $branchId): void
    {
        $query->where(fn (Builder $q) => $q->whereNull('branch_id')->orWhere('branch_id', $branchId));
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
