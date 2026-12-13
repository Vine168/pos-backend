<?php

declare(strict_types=1);

namespace App\Actions\Devices;

use App\Models\Device;
use App\Services\Audit\AuditLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Cuts a device off immediately: deletes its token and ends staff sessions on it.
 */
final readonly class RevokeDevice
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(Device $device, ?Model $actor = null): void
    {
        DB::transaction(function () use ($device, $actor): void {
            $device->tokens()->delete();
            $device->staffSessions()->whereNull('ended_at')->update(['ended_at' => Date::now()]);
            $device->forceFill([
                'revoked_at' => Date::now(),
                'pairing_code_hash' => null,
                'pairing_code_expires_at' => null,
            ])->save();

            $this->audit->log('device.revoked', $device, $actor, branchId: $device->branch_id);
        });
    }
}
