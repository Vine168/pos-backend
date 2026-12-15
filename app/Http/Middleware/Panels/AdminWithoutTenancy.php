<?php

declare(strict_types=1);

namespace App\Http\Middleware\Panels;

use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Livewire\Mechanisms\HandleRequests\HandleRequests;
use Symfony\Component\HttpFoundation\Response;

/**
 * /admin: the platform operator sees every tenant. Only super_admin reaches
 * this middleware (canAccessPanel), and the bypass ends with the request.
 */
final readonly class AdminWithoutTenancy
{
    public function __construct(private TenantContext $tenancy) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->isSuperAdmin(), 403);

        // A Livewire update replays this persistent middleware through a pipeline that
        // ends before the component's action runs, so a closure bypass would be over
        // by then. The bypass lasts the request instead (TenantContext is request-scoped).
        if (app(HandleRequests::class)->isLivewireRoute()) {
            $this->tenancy->bypassForRequest();

            return $next($request);
        }

        return $this->tenancy->withoutTenancy(fn () => $next($request));
    }
}
