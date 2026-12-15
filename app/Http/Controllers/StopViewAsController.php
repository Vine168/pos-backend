<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Admin\ViewAsClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The "Stop viewing" button of the view-as banner: back to the admin's own account. */
final class StopViewAsController extends Controller
{
    public function __invoke(Request $request, ViewAsClient $viewAs): RedirectResponse
    {
        $tenantId = $viewAs->stop($request);

        return redirect()->to($tenantId !== null ? url("/admin/tenants/{$tenantId}") : url('/admin/login'));
    }
}
