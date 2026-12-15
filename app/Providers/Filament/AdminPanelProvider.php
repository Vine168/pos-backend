<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Http\Middleware\Panels\AdminWithoutTenancy;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('admin')
            ->path('admin')
            ->login()
            ->brandName(fn (): string => config('app.name').' Admin')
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
            ->renderHook(PanelsRenderHook::HEAD_END, fn (): \Illuminate\Contracts\View\View => view('pos.partials.assets'))
            ->discoverResources(in: app_path('Filament/Admin/Resources'), for: 'App\Filament\Admin\Resources')
            ->discoverPages(in: app_path('Filament/Admin/Pages'), for: 'App\Filament\Admin\Pages')
            ->pages([
            ])
            ->discoverWidgets(in: app_path('Filament/Admin/Widgets'), for: 'App\Filament\Admin\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                DisableBladeIconComponents::class,
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                AuthenticateSession::class,
                SubstituteBindings::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
                AdminWithoutTenancy::class,
            ], isPersistent: true);
    }
}
