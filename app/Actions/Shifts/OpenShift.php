<?php

declare(strict_types=1);

namespace App\Actions\Shifts;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\Shift;
use App\Services\Audit\AuditLogger;
use App\Services\Pos\ClientIds;
use App\Services\Pos\PosContext;
use App\Services\Time\BusinessDay;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Opens the cash drawer session of a device with its starting float.
 * One open shift per device; retrying with the same id returns it.
 */
final readonly class OpenShift
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(PosContext $context, string $id, int $openingUsdCents, int $openingKhr, ?CarbonImmutable $openedAt = null): Shift
    {
        $id = strtolower($id);
        $existing = Shift::query()->find($id);

        if ($existing !== null) {
            return $existing->device_id === $context->device->id ? $existing : throw new ApiException(ErrorCode::IdConflict);
        }

        ClientIds::assertFree(Shift::class, $id);

        return DB::transaction(function () use ($context, $id, $openingUsdCents, $openingKhr, $openedAt): Shift {
            // Serialise opens on this device.
            $context->device->newQuery()->lockForUpdate()->whereKey($context->device->id)->first();

            if ($context->openShift() !== null) {
                throw new ApiException(ErrorCode::ShiftAlreadyOpen);
            }

            $now = CarbonImmutable::now()->utc();
            $openedAt = $openedAt === null || $openedAt->gt($now) ? $now : $openedAt;

            $shift = Shift::query()->create([
                'id' => $id,
                'branch_id' => $context->branch->id,
                'device_id' => $context->device->id,
                'opened_by' => $context->staff->id,
                'business_date' => BusinessDay::for($openedAt, $context->branch->effectiveTimezone(), (string) $context->branch->business_day_cutoff),
                'opening_cash_usd_cents' => $openingUsdCents,
                'opening_cash_khr' => $openingKhr,
                'opened_at' => $openedAt,
            ]);

            $this->audit->log('shift.opened', $shift, $context->staff, [
                'opening_cash_usd_cents' => $openingUsdCents,
                'opening_cash_khr' => $openingKhr,
            ], $context->branch->id);

            return $shift;
        });
    }
}
