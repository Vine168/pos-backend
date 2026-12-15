<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\UserRole;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\TenantContext;
use Illuminate\Contracts\Session\Session;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use InvalidArgumentException;

/**
 * Admin-Client "View as client": a platform admin sees the client's back office
 * as its owner, view only, for at most 30 minutes. Nothing can be saved or sent
 * (see EnsureViewOnly). Start and stop are written to the client's audit log,
 * which the owner can read.
 */
final readonly class ViewAsClient
{
    public const int MINUTES = 30;

    private const string ADMIN = 'view_as.admin_id';

    private const string UNTIL = 'view_as.until';

    private const string TENANT = 'view_as.tenant_id';

    public function __construct(private TenantContext $tenancy, private AuditLogger $audit) {}

    public static function owner(Tenant $tenant): ?User
    {
        return User::query()->where('tenant_id', $tenant->id)->where('role', UserRole::Owner)->orderBy('id')->first();
    }

    public function start(Request $request, User $admin, Tenant $tenant): User
    {
        $owner = self::owner($tenant);

        if (! $admin->isSuperAdmin() || $owner === null) {
            throw new InvalidArgumentException('Only a platform admin can view a client that has an owner.');
        }

        $this->tenancy->run($tenant->id, fn () => $this->audit->log('admin.view_as_started', $owner, $admin, ['minutes' => self::MINUTES]));

        Auth::guard('web')->login($owner);
        self::session($request)->forget('password_hash_web');
        self::session($request)->put([
            self::ADMIN => $admin->id,
            self::TENANT => $tenant->id,
            self::UNTIL => Date::now()->addMinutes(self::MINUTES)->getTimestamp(),
        ]);

        return $owner;
    }

    /** Back to the admin's own account. Returns the client viewed, or null when not viewing. */
    public function stop(Request $request): ?int
    {
        $adminId = self::session($request)->get(self::ADMIN);
        $tenantId = self::session($request)->get(self::TENANT);
        self::session($request)->forget([self::ADMIN, self::TENANT, self::UNTIL, 'password_hash_web']);

        $admin = is_int($adminId) ? User::query()->find($adminId) : null;

        if ($admin === null || ! $admin->isSuperAdmin()) {
            Auth::guard('web')->logout();

            return null;
        }

        if (is_int($tenantId)) {
            $viewed = Auth::guard('web')->user();
            $this->tenancy->run($tenantId, fn () => $this->audit->log('admin.view_as_stopped', $viewed instanceof User ? $viewed : null, $admin));
        }

        Auth::guard('web')->login($admin);

        return is_int($tenantId) ? $tenantId : null;
    }

    public static function active(Request $request): bool
    {
        return self::session($request)->has(self::ADMIN);
    }

    /** The request's session; the app's store when the request carries none (a Livewire action under test). */
    private static function session(Request $request): Session
    {
        return $request->hasSession() ? $request->session() : app('session.store');
    }

    public static function expired(Request $request): bool
    {
        return (int) self::session($request)->get(self::UNTIL, 0) < Date::now()->getTimestamp();
    }

    public static function until(Request $request): int
    {
        return (int) self::session($request)->get(self::UNTIL, 0);
    }
}
