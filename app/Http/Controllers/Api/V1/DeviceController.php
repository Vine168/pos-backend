<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Devices\PairDevice;
use App\Actions\Devices\SetUpDevice;
use App\Enums\DeviceType;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\DeviceSetupRequest;
use App\Http\Requests\Api\V1\DeviceSetupSignInRequest;
use App\Http\Requests\Api\V1\PairDeviceRequest;
use App\Http\Resources\Api\V1\BranchResource;
use App\Http\Resources\Api\V1\DeviceResource;
use App\Http\Resources\Api\V1\TenantSettingsResource;
use App\Models\Branch;
use App\Services\Auth\LoginFailed;
use App\Services\Auth\OwnerLogin;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;

final class DeviceController extends Controller
{
    /**
     * Pair a device.
     *
     * Exchanges the one-time code from the back office for this device's API token.
     * Send the token as `Authorization: Bearer <token>` on every other request.
     *
     * @unauthenticated
     */
    public function pair(PairDeviceRequest $request, PairDevice $pair): JsonResponse
    {
        $paired = $pair->handle(
            $request->string('code')->toString(),
            array_filter($request->only(['app_version', 'platform']) + ['user_agent' => $request->userAgent()]),
        );

        $device = $paired->device->loadMissing('branch', 'tenant');

        return response()->json([
            'token' => $paired->plainTextToken,
            'device' => new DeviceResource($device),
            'branch' => new BranchResource($device->branch),
            'tenant' => new TenantSettingsResource($device->tenant),
        ], 201);
    }

    /**
     * Device setup: owner sign-in.
     *
     * An owner or manager signs in on the device (phone or email + password) instead of
     * typing a pairing code. Returns a single-use setup token (15 minutes) and the shop's
     * branches with how many devices each has. 5 wrong passwords pause that login for 5 minutes.
     *
     * @unauthenticated
     */
    public function setupSignIn(DeviceSetupSignInRequest $request, SetUpDevice $setup, TenantContext $tenancy): JsonResponse
    {
        try {
            $user = OwnerLogin::attempt($request->string('login')->toString(), $request->string('password')->toString());
        } catch (LoginFailed $e) {
            $minutes = (int) config('pos.login_lock_minutes');

            throw $e->locked
                ? new ApiException(ErrorCode::LoginLocked, replace: ['minutes' => max(1, (int) ceil($e->retryAfterSeconds / 60))], headers: ['Retry-After' => (string) $e->retryAfterSeconds])
                : new ApiException(ErrorCode::InvalidLogin, errors: ['attempts_left' => [(string) $e->attemptsLeft]], replace: ['left' => $e->attemptsLeft, 'minutes' => $minutes]);
        }

        if ($user->tenant?->isActive() !== true) {
            throw new ApiException(ErrorCode::TenantSuspended);
        }

        $tenancy->set((int) $user->tenant_id);
        $branches = Branch::query()->where('active', true)
            ->withCount(['devices' => fn ($q) => $q->whereNull('revoked_at')])
            ->orderBy('id')->get();

        return response()->json([
            'setup_token' => $setup->begin($user),
            'expires_in' => SetUpDevice::TOKEN_MINUTES * 60,
            'user' => ['name' => $user->name],
            'tenant' => ['name' => $user->tenant->name],
            'branches' => $branches->map(fn (Branch $b): array => ['id' => $b->id, 'name' => $b->name, 'devices_count' => (int) $b->getAttribute('devices_count')])->all(),
            'device_types' => DeviceType::values(),
        ]);
    }

    /**
     * Device setup: create this device.
     *
     * Uses the setup token once: creates the device in the chosen branch and returns its
     * API token, like pairing does.
     *
     * @unauthenticated
     */
    public function setup(DeviceSetupRequest $request, SetUpDevice $setup): JsonResponse
    {
        $paired = $setup->finish(
            $request->string('setup_token')->toString(),
            $request->integer('branch_id'),
            DeviceType::from($request->string('type')->toString()),
            $request->string('name')->toString(),
            array_filter($request->only(['app_version', 'platform']) + ['user_agent' => $request->userAgent()]),
        );

        $device = $paired->device->loadMissing('branch', 'tenant');

        return response()->json([
            'token' => $paired->plainTextToken,
            'device' => new DeviceResource($device),
            'branch' => new BranchResource($device->branch),
            'tenant' => new TenantSettingsResource($device->tenant),
        ], 201);
    }
}
