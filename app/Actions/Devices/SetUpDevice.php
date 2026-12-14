<?php

declare(strict_types=1);

namespace App\Actions\Devices;

use App\Data\PairedDevice;
use App\Enums\DeviceType;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\Branch;
use App\Models\Device;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\PlanLimits;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Device setup by an owner or manager on the device itself (instead of a pairing code):
 * `begin()` trades their sign-in for a short-lived, single-use setup token; `finish()`
 * creates the device in the chosen branch and returns its API token.
 */
final readonly class SetUpDevice
{
    public const int TOKEN_MINUTES = 15;

    public function __construct(private TenantContext $tenancy, private AuditLogger $audit) {}

    public function begin(User $user): string
    {
        $token = Str::random(48);
        Cache::put(self::cacheKey($token), ['user_id' => $user->id, 'tenant_id' => $user->tenant_id], Date::now()->addMinutes(self::TOKEN_MINUTES));

        return $token;
    }

    /** @return array{user: User, tenant_id: int} */
    public function peek(string $token): array
    {
        /** @var array{user_id: int, tenant_id: int}|null $data */
        $data = Cache::get(self::cacheKey($token));
        $user = $data === null ? null : User::query()->find($data['user_id']);

        if ($user === null || ! $user->active || ! $user->isTenantUser() || $user->tenant?->isActive() !== true) {
            throw new ApiException(ErrorCode::SetupTokenInvalid);
        }

        return ['user' => $user, 'tenant_id' => $data['tenant_id']];
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public function finish(string $token, int $branchId, DeviceType $type, string $name, array $meta = []): PairedDevice
    {
        ['user' => $user, 'tenant_id' => $tenantId] = $this->peek($token);
        $this->tenancy->set($tenantId);

        $branch = Branch::query()->where('active', true)->find($branchId)
            ?? throw new ApiException(ErrorCode::ValidationFailed, errors: ['branch_id' => [__('validation.exists', ['attribute' => 'branch'])]]);

        PlanLimits::assertCanAddDevice($user->tenant);

        return DB::transaction(function () use ($token, $branch, $type, $name, $meta, $user): PairedDevice {
            // Single use: a second request with the same token is refused.
            if (! Cache::pull(self::cacheKey($token))) {
                throw new ApiException(ErrorCode::SetupTokenInvalid);
            }

            $device = Device::query()->create(['branch_id' => $branch->id, 'name' => trim($name), 'type' => $type]);
            $device->forceFill(['paired_at' => Date::now(), 'last_seen_at' => Date::now(), 'meta' => $meta === [] ? null : $meta])->save();
            $plain = $device->createToken('pos-device')->plainTextToken;

            $this->audit->log('device.set_up', $device, $user, ['type' => $type->value, 'meta' => $meta], $branch->id);

            return new PairedDevice($device, $plain);
        });
    }

    private static function cacheKey(string $token): string
    {
        return 'device-setup:'.hash('sha256', $token);
    }
}
