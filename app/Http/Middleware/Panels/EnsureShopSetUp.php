<?php

declare(strict_types=1);

namespace App\Http\Middleware\Panels;

use App\Filament\Office\Pages\Setup;
use App\Models\User;
use App\Services\Onboarding\SetupWizard;
use Closure;
use Filament\Facades\Filament;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The owner of a shop that has not finished the setup wizard is sent to it first.
 */
final class EnsureShopSetUp
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->isOwner() && $user->tenant !== null
            && SetupWizard::needsSetup($user->tenant)
            && ! $request->hasHeader('X-Livewire')
            && $request->isMethod('GET')
            && ! $request->routeIs(Setup::getRouteName(Filament::getPanel('office')))) {
            return redirect(Setup::getUrl(panel: 'office'));
        }

        return $next($request);
    }
}
