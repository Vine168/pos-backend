<?php

declare(strict_types=1);

namespace App\Http\Middleware\Panels;

use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * /office: every query runs for the signed-in owner/manager's tenant only.
 * Persistent, so Livewire update requests are scoped too.
 */
final readonly class SetOfficeTenant
{
    public function __construct(private TenantContext $tenancy) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->isTenantUser() && $user->tenant_id !== null, 403);

        $this->tenancy->set($user->tenant_id);
        app()->setLocale($user->locale ?? $user->tenant?->preference('office_locale') ?? $user->tenant->locale ?? config('app.locale'));

        return $next($request);
    }
}
