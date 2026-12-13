<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Devices\PairDevice;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\PairDeviceRequest;
use App\Http\Resources\Api\V1\BranchResource;
use App\Http\Resources\Api\V1\DeviceResource;
use App\Http\Resources\Api\V1\TenantSettingsResource;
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
}
