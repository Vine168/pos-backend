<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Staff\LoginStaffWithPin;
use App\Http\Controllers\Controller;
use App\Http\Middleware\RequireStaffSession;
use App\Http\Requests\Api\V1\StaffPinLoginRequest;
use App\Http\Resources\Api\V1\StaffResource;
use App\Models\Device;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Date;

final class StaffAuthController extends Controller
{
    /**
     * Staff PIN login.
     *
     * Signs a staff member in on this device. Send the returned `staff_token`
     * as the `X-Staff-Token` header on requests made as that staff member.
     */
    public function pinLogin(StaffPinLoginRequest $request, LoginStaffWithPin $login): JsonResponse
    {
        /** @var Device $device */
        $device = $request->user();

        $result = $login->handle($device, $request->integer('staff_id'), $request->string('pin')->toString());

        return response()->json([
            'staff_token' => $result->plainTextToken,
            'staff' => new StaffResource($result->staff),
            'started_at' => $result->session->started_at->toIso8601ZuluString(),
        ]);
    }

    /**
     * Staff logout.
     *
     * Ends the staff session given in `X-Staff-Token`.
     */
    public function logout(Request $request): Response
    {
        RequireStaffSession::session($request)->forceFill(['ended_at' => Date::now()])->save();

        return response()->noContent();
    }
}
