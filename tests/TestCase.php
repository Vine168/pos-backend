<?php

declare(strict_types=1);

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * The app instance lives for the whole test, unlike in production, so:
     * - the token guard would keep the device of an earlier request: forget it,
     *   so each request authenticates from its own headers;
     * - `auth:sanctum` leaves sanctum as the default guard: restore the previous
     *   default, so later actingAs() calls still sign in on the web guard.
     */
    public function call($method, $uri, $parameters = [], $cookies = [], $files = [], $server = [], $content = null)
    {
        $auth = $this->app?->make('auth');
        $default = $auth?->getDefaultDriver();
        $auth?->guard('sanctum')->forgetUser();

        try {
            return parent::call($method, $uri, $parameters, $cookies, $files, $server, $content);
        } finally {
            if ($default !== null) {
                $auth?->shouldUse($default);
            }
        }
    }
}
