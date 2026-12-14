<?php

declare(strict_types=1);

namespace App\Http\Middleware\Panels;

use App\Filament\Office\Pages\Subscription;
use App\Models\User;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A shop suspended for an unpaid invoice: its owner may sign in, but only to
 * the subscription page (to see what to pay) and to sign out. Persistent, so
 * Livewire requests from other pages are refused too.
 */
final class RestrictSuspendedOffice
{
    private const string LOGOUT = 'filament.office.auth.logout';

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || $user->tenant === null || $user->tenant->isActive()) {
            return $next($request);
        }

        if (in_array($request->route()?->getName(), [Subscription::getRouteName(Filament::getPanel('office')), self::LOGOUT], true)) {
            return $next($request);
        }

        abort_if($request->hasHeader('X-Livewire'), 403);

        return redirect()->to(Subscription::getUrl(panel: 'office'));
    }
}
