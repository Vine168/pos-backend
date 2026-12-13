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

        if (! $staff->worksAt($device->branch_id)) {
            throw new ApiException(ErrorCode::StaffNotAllowedHere);
        }

        if ($staff->isLocked()) {
            throw new ApiException(ErrorCode::StaffLocked);
        }

        if (! $staff->checkPin($pin)) {
            $this->recordFailure($staff);

            throw new ApiException($staff->isLocked() ? ErrorCode::StaffLocked : ErrorCode::InvalidPin);
        }

        return DB::transaction(function () use ($device, $staff): StaffLogin {
            $staff->forceFill(['failed_pin_attempts' => 0, 'locked_until' => null])->save();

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

    private function recordFailure(Staff $staff): void
    {
        $attempts = $staff->failed_pin_attempts + 1;
        $lock = $attempts >= (int) config('pos.pin_max_attempts');

        $staff->forceFill([
            'failed_pin_attempts' => $lock ? 0 : $attempts,
            'locked_until' => $lock ? Date::now()->addMinutes((int) config('pos.pin_lock_minutes')) : $staff->locked_until,
        ])->save();
    }
}
