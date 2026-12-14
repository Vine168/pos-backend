<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Office\Auth\ForgotPassword;
use App\Filament\Office\Auth\Login;
use App\Filament\Office\Auth\Signup;
use App\Http\Middleware\Panels\EnsureShopSetUp;
use App\Http\Middleware\Panels\RestrictSuspendedOffice;
use App\Http\Middleware\Panels\SetGuestLocale;
use App\Http\Middleware\Panels\SetOfficeTenant;
use App\Models\User;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class OfficePanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('office')
            ->path('office')
            ->login(Login::class)
            ->registration(Signup::class)
            ->passwordReset(ForgotPassword::class, ForgotPassword::class)
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): View => view('pos.partials.assets'))
            ->brandName(fn (): string => auth()->user() instanceof User ? (auth()->user()->tenant->name ?? config('app.name')) : config('app.name'))
            ->databaseNotifications(false)
            ->sidebarCollapsibleOnDesktop()
            // Design tokens (pos-design-handoff/design/tokens.json)
            ->colors([
                'primary' => Color::hex('#2B45C7'),
                'success' => Color::hex('#15803D'),
                'warning' => Color::hex('#B45309'),
                'danger' => Color::hex('#C62828'),
                'info' => Color::hex('#0369A1'),
                'gray' => Color::Slate,
            ])
            ->font('Kantumruy Pro')
            // The design (pos-design-handoff) is light only.
            ->darkMode(false)
            ->discoverResources(in: app_path('Filament/Office/Resources'), for: 'App\\Filament\\Office\\Resources')
            ->discoverPages(in: app_path('Filament/Office/Pages'), for: 'App\\Filament\\Office\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Office/Widgets'), for: 'App\\Filament\\Office\\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                SetGuestLocale::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                SetOfficeTenant::class,
                RestrictSuspendedOffice::class,
                EnsureShopSetUp::class,
            ], isPersistent: true);
    }
}
