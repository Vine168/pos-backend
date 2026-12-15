<?php

declare(strict_types=1);

namespace App\Http\Middleware\Panels;

use App\Services\Admin\ViewAsClient;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Back office while a platform admin views it as the client (ViewAsClient):
 * view only. Two locks:
 *  - requests that could change something are refused: any non-GET request
 *    other than a Livewire update, and Livewire calls that are not on the
 *    read-only list (opening an action, saving, uploading, events);
 *  - the database connection is read only for the whole request, so anything
 *    missed still cannot write.
 * The view ends by itself after ViewAsClient::MINUTES.
 *
 * Runs on the real request, never as Livewire persistent middleware: Livewire
 * replays that middleware on a GET of the page before the action, so it would
 * see a read and lift the read-only mode before the write.
 */
final class EnsureViewOnly
{
    /** Livewire calls that only change what is shown (pages, sorting, refresh). */
    public const array READ_CALLS = [
        '$refresh', '__lazyLoad', 'loadTable',
        'gotoPage', 'nextPage', 'previousPage', 'setPage', 'resetPage',
        'sortTable', 'resetTableSearch', 'removeTableFilter', 'removeTableFilters', 'resetTableFiltersForm',
        'unmountAction', 'unmountTableAction', 'unmountFormComponentAction',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if (! ViewAsClient::active($request) || $request->routeIs('view-as.stop')) {
            return $next($request);
        }

        // Time is up, or "Sign out" in the back office: back to the admin's own account.
        if (ViewAsClient::expired($request) || $request->routeIs('filament.*.auth.logout')) {
            $tenantId = app(ViewAsClient::class)->stop($request);
            abort_if($request->hasHeader('X-Livewire'), 403, __('admin.view_as.ended'));

            return redirect()->to($tenantId !== null ? url("/admin/tenants/{$tenantId}") : url('/admin'));
        }

        abort_if($this->writes($request), 403, __('admin.view_as.blocked'));

        DB::statement('SET SESSION CHARACTERISTICS AS TRANSACTION READ ONLY');

        try {
            return $next($request);
        } finally {
            DB::statement('SET SESSION CHARACTERISTICS AS TRANSACTION READ WRITE');
        }
    }

    private function writes(Request $request): bool
    {
        if ($request->isMethodSafe()) {
            return false;
        }

        if (! $request->hasHeader('X-Livewire')) {
            return true;
        }

        foreach ((array) $request->input('components', []) as $component) {
            foreach ((array) ($component['calls'] ?? []) as $call) {
                if (! $this->reads((array) $call)) {
                    Log::info('view_as.blocked', ['method' => $call['method'] ?? null, 'field_method' => $call['params'][1] ?? null]);

                    return true;
                }
            }
        }

        return false;
    }

    /** @param  array<mixed>  $call */
    private function reads(array $call): bool
    {
        $method = $call['method'] ?? null;

        // Fields load what they show through their own getters (uploaded files, select options).
        if ($method === 'callSchemaComponentMethod') {
            $fieldMethod = $call['params'][1] ?? null;

            return is_string($fieldMethod) && str_starts_with($fieldMethod, 'get');
        }

        return in_array($method, self::READ_CALLS, true);
    }
}
