<?php

declare(strict_types=1);

namespace App\Providers;

use App\Services\Tenancy\TenantContext;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One tenant context per request / job lifecycle.
        $this->app->scoped(TenantContext::class);
    }

    public function boot(): void
    {
        // Fail loudly on lazy loading, silently discarded attributes and missing attributes.
        Model::shouldBeStrict(! $this->app->isProduction());

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        // Default limiter for /api (applied by throttleApi()). Keyed by the
        // authenticated device/user when present, otherwise by IP. Stricter
        // limiters for PIN login and payments are added with those endpoints.
        RateLimiter::for('api', function (Request $request): Limit {
            $user = $request->user();

            return Limit::perMinute(120)->by(
                $user !== null ? $user::class.':'.$user->getAuthIdentifier() : 'ip:'.$request->ip(),
            );
        });
    }
}
