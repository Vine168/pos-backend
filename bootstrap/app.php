<?php

declare(strict_types=1);

use App\Exceptions\ApiExceptionRenderer;
use App\Http\Middleware\EnsureDevice;
use App\Http\Middleware\RequireStaffSession;
use App\Http\Middleware\SetLocaleFromRequest;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware(SubstituteBindings::class)
                ->prefix('webhooks')
                ->name('webhooks.')
                ->group(base_path('routes/webhooks.php'));
        },
    )
    // Devices authorise private channels with their token (POST /api/v1/broadcasting/auth).
    ->withBroadcasting(__DIR__.'/../routes/channels.php', [
        'prefix' => 'api/v1',
        'middleware' => ['api', 'auth:sanctum', 'device'],
    ])
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->throttleApi();
        // Global (not just the api group) so unmatched API routes are localized too.
        $middleware->prepend(SetLocaleFromRequest::class);
        $middleware->alias([
            'device' => EnsureDevice::class,
            'staff' => RequireStaffSession::class,
        ]);
        // The device sets the shop (tenant) before route-model binding looks up
        // tenant-owned models such as {order}; otherwise the lookup has no tenant.
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureDevice::class);
        // Admin "View as client": view only on the real request, which for a back-office
        // action is Livewire's update endpoint in the web group (Livewire's persistent
        // middleware only replays a GET of the page, too late to guard the action).
        $middleware->web(append: [App\Http\Middleware\Panels\EnsureViewOnly::class]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => ApiExceptionRenderer::shouldRender($request),
        );
        $exceptions->render(new ApiExceptionRenderer);
        // A write while an admin views the back office as the client (EnsureViewOnly): view only.
        $exceptions->map(fn (Illuminate\Database\QueryException $e): Throwable => $e->getCode() === '25006'
            ? new Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException(__('admin.view_as.blocked'), $e)
            : $e);
    })->create();
