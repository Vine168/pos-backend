<?php

declare(strict_types=1);

namespace App\Events;

/**
 * Admin "Force resync" (`device.resync`): the devices of a branch (or one of
 * them, by device_id) download everything again and send what they still hold.
 */
final class DeviceResyncRequested extends BranchBroadcast
{
    public static function for(int $tenantId, int $branchId, ?int $deviceId): self
    {
        return new self($tenantId, $branchId, ['device_id' => $deviceId]);
    }

    public function broadcastAs(): string
    {
        return 'device.resync';
    }
}
