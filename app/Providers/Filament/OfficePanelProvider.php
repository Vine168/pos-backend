<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Office\Auth\ForgotPassword;
use App\Filament\Office\Auth\Login;
use App\Filament\Office\Auth\Signup;
use App\Http\Middleware\Panels\EnsureShopSetUp;
use App\Http\Middleware\Panels\EnsureViewOnly;
use App\Http\Middleware\Panels\RestrictSuspendedOffice;
use App\Http\Middleware\Panels\SetGuestLocale;
use App\Http\Middleware\Panels\SetOfficeTenant;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\View\View;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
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
            ->renderHook(PanelsRenderHook::BODY_START, fn (): View => view('pos.office.view-as-banner'))
            // BO-Dashboard shell: no top bar; product mark, shop/branch switcher, nav, then who is signed in.
            ->brandName(config('app.name'))
            ->brandLogo(fn (): View => view('pos.office.brand'))
            ->topbar(false)
            ->breadcrumbs(false)
            ->userMenu(false)
            ->sidebarWidth('15rem')
            ->maxContentWidth(Width::Full)
            ->renderHook(PanelsRenderHook::SIDEBAR_NAV_START, fn (): string => Blade::render("@livewire('office.shop-switcher')"))
            ->renderHook(PanelsRenderHook::SIDEBAR_FOOTER, fn (): string => Blade::render("@livewire('office.sidebar-footer')"))
            ->renderHook(PanelsRenderHook::BODY_END, fn (): View => view('pos.office.tabbar'))
            ->databaseNotifications(false)
            // Design tokens (pos-design-handoff/design/tokens.json)
            ->colors([
                'primary' => Color::hex('#2B45C7'),
                'success' => Color::hex('#15803D'),
                'warning' => Color::hex('#B45309'),
                'danger' => Color::hex('#C62828'),
                'info' => Color::hex('#0369A1'),
                'gray' => Color::Slate,
            ])
            ->font('Inter')
            // The design (pos-design-handoff) is light only.
            ->darkMode(false)
            ->discoverClusters(in: app_path('Filament/Office/Clusters'), for: 'App\\Filament\\Office\\Clusters')
            ->discoverResources(in: app_path('Filament/Office/Resources'), for: 'App\\Filament\\Office\\Resources')
            ->discoverPages(in: app_path('Filament/Office/Pages'), for: 'App\\Filament\\Office\\Pages')
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                SetGuestLocale::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                EnsureViewOnly::class, // not persistent: see bootstrap/app.php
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
