<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * The app instance lives for the whole test, so the token guard would keep
     * the first device it authenticated, and `auth:sanctum` would leave sanctum
     * as the default guard. On token requests, forget guards first (each request
     * authenticates from its own headers, as in production) and restore the
     * default guard afterwards (so later actingAs() calls hit the web guard).
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        if (! isset($server['HTTP_AUTHORIZATION'])) {
            return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        }

        $auth = $this->app?->make('auth');
        $default = $auth?->getDefaultDriver();
        $auth?->forgetGuards();

        try {
            return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        } finally {
            if ($default !== null) {
                $auth?->shouldUse($default);
            }
        }
    }
}
