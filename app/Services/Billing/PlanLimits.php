<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Tenant;

/**
 * Branch and device limits of the shop's plan (no subscription or null limit =
 * unlimited). Devices count while they are not removed (revoked).
 */
final class PlanLimits
{
    /** @return array{branches: array{used: int, max: int|null}, devices: array{used: int, max: int|null}} */
    public static function usage(Tenant $tenant): array
    {
        $plan = $tenant->subscription?->plan;

        return [
            'branches' => ['used' => Branch::query()->where('tenant_id', $tenant->id)->count(), 'max' => $plan?->max_branches],
            'devices' => ['used' => Device::query()->where('tenant_id', $tenant->id)->whereNull('revoked_at')->count(), 'max' => $plan?->max_devices],
        ];
    }

    public static function canAddBranch(Tenant $tenant): bool
    {
        $usage = self::usage($tenant)['branches'];

        return $usage['max'] === null || $usage['used'] < $usage['max'];
    }

    /** @param  Device|null  $device  a removed device coming back counts as a new one */
    public static function canAddDevice(Tenant $tenant, ?Device $device = null): bool
    {
        if ($device !== null && $device->exists && $device->revoked_at === null) {
            return true;
        }

        $usage = self::usage($tenant)['devices'];

        return $usage['max'] === null || $usage['used'] < $usage['max'];
    }

    public static function assertCanAddDevice(Tenant $tenant, ?Device $device = null): void
    {
        if (! self::canAddDevice($tenant, $device)) {
            throw new ApiException(ErrorCode::PlanLimitReached, replace: ['what' => __('billing.devices')]);
        }
    }
}
