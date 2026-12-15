<?php

declare(strict_types=1);

namespace App\Actions\Admin;

use App\Events\DeviceResyncRequested;
use App\Models\Device;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\TenantContext;

/**
 * Admin-Client / Admin-Support "Force resync": the client's devices (or one)
 * download everything again and send what they still hold. Devices that are
 * offline get it when they come back (they refresh on start anyway). Audited.
 */
final readonly class RequestDeviceResync
{
    public function __construct(private TenantContext $tenancy, private AuditLogger $audit) {}

    /** @return int devices asked */
    public function handle(Tenant $tenant, User $admin, ?Device $device = null): int
    {
        return $this->tenancy->run($tenant->id, function () use ($tenant, $admin, $device): int {
            $devices = Device::query()->whereNull('revoked_at')->whereNotNull('paired_at')
                ->when($device !== null, fn ($q) => $q->whereKey($device->id))
                ->get(['id', 'branch_id']);

            if ($device !== null) {
                foreach ($devices as $one) {
                    DeviceResyncRequested::dispatch($tenant->id, $one->branch_id, ['device_id' => $one->id]);
                }
            } else {
                foreach ($devices->pluck('branch_id')->unique() as $branchId) {
                    DeviceResyncRequested::dispatch($tenant->id, (int) $branchId, ['device_id' => null]);
                }
            }

            $this->audit->log('admin.resync_requested', $device ?? $tenant, $admin, ['devices' => $devices->count()]);

            return $devices->count();
        });
    }
}
