<?php

declare(strict_types=1);

namespace App\Actions\Devices;

use App\Data\PairedDevice;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\Device;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\PlanLimits;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Exchanges a valid pairing code for a device API token. Any previous token of
 * the device is revoked, so a device has exactly one live token.
 */
final readonly class PairDevice
{
    public function __construct(private TenantContext $tenancy, private AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $meta
     */
    public function handle(string $code, array $meta = []): PairedDevice
    {
        // No tenant is known yet: the code itself identifies the device.
        $device = $this->tenancy->withoutTenancy(fn () => Device::query()
            ->where('pairing_code_hash', GeneratePairingCode::hash($code))
            ->where('pairing_code_expires_at', '>', Date::now())
            ->first());

        if ($device === null || $device->tenant?->isActive() !== true) {
            throw new ApiException(ErrorCode::InvalidPairingCode);
        }

        // From here on this request acts for the device's tenant.
        $this->tenancy->set($device->tenant_id);

        // A removed device paired again takes a device slot of the plan again.
        PlanLimits::assertCanAddDevice($device->tenant, $device);

        return DB::transaction(function () use ($device, $meta): PairedDevice {
            $device->tokens()->delete();

            $device->forceFill([
                'pairing_code_hash' => null,
                'pairing_code_expires_at' => null,
                'paired_at' => Date::now(),
                'revoked_at' => null,
                'last_seen_at' => Date::now(),
                'meta' => $meta === [] ? $device->meta : $meta,
            ])->save();

            $token = $device->createToken('pos-device')->plainTextToken;

            $this->audit->log('device.paired', $device, $device, ['meta' => $meta], $device->branch_id);

            return new PairedDevice($device, $token);
        });
    }
}
