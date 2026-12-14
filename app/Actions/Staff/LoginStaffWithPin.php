<?php

declare(strict_types=1);

namespace App\Actions\Staff;

use App\Data\StaffLogin;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\Device;
use App\Models\Staff;
use App\Models\StaffSession;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Signs a staff member in on a device with their PIN. The staff member is
 * picked from the bootstrap staff list (by id), so PINs need not be unique.
 * Wrong PINs count up and lock the staff member for a while.
 */
final readonly class LoginStaffWithPin
{
    public function handle(Device $device, int $staffId, string $pin): StaffLogin
    {
        $staff = Staff::query()->whereKey($staffId)->where('active', true)->first();

        // Same answer for "no such staff" and "wrong PIN" so ids cannot be probed.
        if ($staff === null) {
            throw new ApiException(ErrorCode::InvalidPin);
        }

        // BO-Staff: kitchen staff don't sell; kitchen screens need no PIN.
        if (! $staff->worksAt($device->branch_id) || ! $staff->role->canUsePos()) {
            throw new ApiException(ErrorCode::StaffNotAllowedHere);
        }

        if ($staff->isLocked()) {
            throw new ApiException(ErrorCode::StaffLocked);
        }

        if (! $staff->checkPin($pin)) {
            $staff->registerFailedPin();

            throw new ApiException($staff->isLocked() ? ErrorCode::StaffLocked : ErrorCode::InvalidPin);
        }

        return DB::transaction(function () use ($device, $staff): StaffLogin {
            $staff->clearFailedPins();

            // One active staff session per device.
            $device->staffSessions()->whereNull('ended_at')->update(['ended_at' => Date::now()]);

            $token = Str::random(64);
            $session = StaffSession::query()->create([
                'device_id' => $device->id,
                'staff_id' => $staff->id,
                'token_hash' => hash('sha256', $token),
                'started_at' => Date::now(),
                'last_activity_at' => Date::now(),
            ]);

            return new StaffLogin($staff, $session, $token);
        });
    }
}
