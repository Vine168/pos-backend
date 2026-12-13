<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\Device;
use App\Models\Staff;
use App\Models\StaffSession;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Symfony\Component\HttpFoundation\Response;

/**
 * For routes that act as a staff member: requires a live staff session on this
 * device (X-Staff-Token header). Exposes it as request attributes
 * `staff` and `staff_session`; use StaffSessionResolver helpers to read them.
 */
final class RequireStaffSession
{
    public const string HEADER = 'X-Staff-Token';

    public function handle(Request $request, Closure $next): Response
    {
        $device = $request->user();
        $token = $request->header(self::HEADER);

        if (! $device instanceof Device || ! is_string($token) || $token === '') {
            throw new ApiException(ErrorCode::StaffSessionRequired);
        }

        $session = StaffSession::query()
            ->with('staff')
            ->where('device_id', $device->id)
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('ended_at')
            ->first();

        $idleLimit = Date::now()->subHours((int) config('pos.staff_session_idle_hours'));

        if ($session === null || ! $session->staff instanceof Staff || ! $session->staff->active || $session->last_activity_at->lt($idleLimit)) {
            $session?->forceFill(['ended_at' => Date::now()])->save();

            throw new ApiException(ErrorCode::StaffSessionRequired);
        }

        if ($session->last_activity_at->lt(Date::now()->subMinute())) {
            $session->forceFill(['last_activity_at' => Date::now()])->saveQuietly();
        }

        $request->attributes->set('staff_session', $session);
        $request->attributes->set('staff', $session->staff);

        return $next($request);
    }

    public static function staff(Request $request): Staff
    {
        $staff = $request->attributes->get('staff');

        return $staff instanceof Staff ? $staff : throw new ApiException(ErrorCode::StaffSessionRequired);
    }

    public static function session(Request $request): StaffSession
    {
        $session = $request->attributes->get('staff_session');

        return $session instanceof StaffSession ? $session : throw new ApiException(ErrorCode::StaffSessionRequired);
    }
}
