<?php

declare(strict_types=1);

namespace App\Services\Pos;

use App\Data\Pos\ApprovalInput;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\Staff;

/**
 * Resolves who approves a sensitive action (void, refund, price override,
 * discount over the cashier limit). A manager signed in approves their own
 * actions; anyone else needs a manager of the branch to enter their PIN.
 *
 * Wrong PINs count towards that manager's lockout, so call this BEFORE opening
 * the action's transaction (a rollback would otherwise undo the count).
 */
final readonly class ManagerApproval
{
    public function resolve(PosContext $context, ?ApprovalInput $approval): Staff
    {
        if ($context->staff->isManager()) {
            return $context->staff;
        }

        if ($approval === null) {
            throw new ApiException(ErrorCode::ManagerApprovalRequired);
        }

        $manager = Staff::query()->whereKey($approval->staffId)->where('active', true)->first();

        if ($manager === null || ! $manager->isManager() || ! $manager->worksAt($context->branch->id)) {
            throw new ApiException(ErrorCode::ManagerApprovalInvalid);
        }

        if ($manager->isLocked()) {
            throw new ApiException(ErrorCode::StaffLocked);
        }

        if (! $manager->checkPin($approval->pin)) {
            $manager->registerFailedPin();

            throw new ApiException($manager->isLocked() ? ErrorCode::StaffLocked : ErrorCode::ManagerApprovalInvalid);
        }

        $manager->clearFailedPins();

        return $manager;
    }
}
