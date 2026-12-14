<?php

declare(strict_types=1);

namespace App\Services\Pos;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Http\Middleware\RequireStaffSession;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Shift;
use App\Models\Staff;
use Illuminate\Http\Request;

/**
 * Who is acting on the POS: the paired device (and so its branch) and the
 * staff member signed in on it.
 */
final readonly class PosContext
{
    public function __construct(
        public Device $device,
        public Staff $staff,
        public Branch $branch,
    ) {}

    public static function fromRequest(Request $request): self
    {
        $device = $request->user();

        if (! $device instanceof Device) {
            throw new ApiException(ErrorCode::NotADevice);
        }

        return new self($device, RequireStaffSession::staff($request), $device->branch);
    }

    /** Records of other branches are invisible to this device. */
    public function assertBranch(int $branchId): void
    {
        if ($branchId !== $this->branch->id) {
            throw new ApiException(ErrorCode::NotFound);
        }
    }

    public function openShift(bool $lock = false): ?Shift
    {
        $query = Shift::query()->where('device_id', $this->device->id)->whereNull('closed_at');

        if ($lock) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    public function requireOpenShift(bool $lock = false): Shift
    {
        return $this->openShift($lock) ?? throw new ApiException(ErrorCode::ShiftNotOpen);
    }
}
