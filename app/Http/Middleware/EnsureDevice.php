<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\Device;
use App\Services\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after auth:sanctum on device routes: the token must belong to a paired,
 * non-revoked device of an active tenant. Sets the tenant context from it.
 */
final readonly class EnsureDevice
{
    public function __construct(private TenantContext $tenancy) {}

    public function handle(Request $request, Closure $next): Response
    {
        $device = $request->user();

        if (! $device instanceof Device) {
            throw new ApiException(ErrorCode::NotADevice);
        }

        if ($device->isRevoked()) {
            throw new ApiException(ErrorCode::DeviceRevoked);
        }

        $this->tenancy->set($device->tenant_id);

        if ($device->tenant?->isActive() !== true) {
            throw new ApiException(ErrorCode::TenantSuspended);
        }

        if ($device->last_seen_at === null || $device->last_seen_at->lt(Date::now()->subMinute())) {
            $device->forceFill(['last_seen_at' => Date::now()])->saveQuietly();
        }

        return $next($request);
    }
}
