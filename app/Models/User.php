<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\UserRole;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Someone who signs in to a panel with email or phone + password:
 * super_admin (platform, tenant_id null) or owner/manager of one tenant.
 *
 * @property UserRole $role
 */
class User extends Authenticatable implements FilamentUser
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $fillable = ['tenant_id', 'name', 'email', 'phone', 'phone_verified_at', 'password', 'role', 'locale', 'active'];

    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'phone_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => UserRole::class,
            'active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === UserRole::SuperAdmin && $this->tenant_id === null;
    }

    public function isTenantUser(): bool
    {
        return $this->tenant_id !== null && in_array($this->role, [UserRole::Owner, UserRole::Manager], true);
    }

    public function isOwner(): bool
    {
        return $this->isTenantUser() && $this->role === UserRole::Owner;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if (! $this->active) {
            return false;
        }

        return match ($panel->getId()) {
            'admin' => $this->isSuperAdmin(),
            // An owner of a shop suspended for billing may still sign in, to the subscription page only.
            'office' => $this->isTenantUser() && ($this->tenant?->isActive() === true
                || ($this->tenant?->isSuspendedForBilling() === true && $this->role === UserRole::Owner)),
            default => false,
        };
    }
}
