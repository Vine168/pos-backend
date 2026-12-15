<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Models\User;
use App\Services\Admin\OwnerResetLink;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The page a "Copy reset link" opens (signed, one hour, one use): the owner
 * chooses a new back-office password. A used or old link says so plainly.
 */
final class OwnerSetPasswordController extends Controller
{
    public function show(Request $request, int $user): View
    {
        $owner = $this->owner($request, $user);

        return view('pos.auth.set-password', ['owner' => $owner]);
    }

    public function store(Request $request, int $user, TenantContext $tenancy, AuditLogger $audit): RedirectResponse|View
    {
        $owner = $this->owner($request, $user);
        if ($owner === null) {
            return view('pos.auth.set-password', ['owner' => null]);
        }

        $data = $request->validate(
            ['password' => ['required', 'string', 'min:8', 'max:255', 'confirmed']],
            [],
            ['password' => __('onboarding.forgot.new_password')],
        );

        $owner->update(['password' => $data['password']]);
        $tenancy->run((int) $owner->tenant_id, fn () => $audit->log('user.password_reset', $owner, $owner, ['via' => 'support_link']));

        return redirect()->to(url('/office/login'))->with('status', __('admin.reset_link.done'));
    }

    private function owner(Request $request, int $id): ?User
    {
        $owner = User::query()->withoutGlobalScopes()->find($id);
        if ($owner !== null) {
            app()->setLocale(in_array($owner->locale, ['km', 'en'], true) ? $owner->locale : 'km');
        }

        return $owner !== null && $owner->role === UserRole::Owner && $owner->tenant_id !== null && $owner->active
            && OwnerResetLink::valid($owner, $request->query('f'))
            ? $owner
            : null;
    }
}
