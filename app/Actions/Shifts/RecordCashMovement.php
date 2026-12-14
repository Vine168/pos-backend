<?php

declare(strict_types=1);

namespace App\Actions\Shifts;

use App\Enums\CashMovementType;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Models\CashMovement;
use App\Models\Shift;
use App\Services\Audit\AuditLogger;
use App\Services\Pos\ClientIds;
use App\Services\Pos\PosContext;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Cash put into or taken out of the drawer outside of sales (float top-up,
 * paying a supplier...). Opens the drawer, so it is audited. Idempotent by id.
 */
final readonly class RecordCashMovement
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(PosContext $context, Shift $shift, string $id, CashMovementType $type, int $usdCents, int $khr, string $reason): CashMovement
    {
        $id = strtolower($id);
        $existing = CashMovement::query()->find($id);

        if ($existing !== null) {
            return $existing->shift_id === $shift->id ? $existing : throw new ApiException(ErrorCode::IdConflict);
        }

        ClientIds::assertFree(CashMovement::class, $id);

        return DB::transaction(function () use ($context, $shift, $id, $type, $usdCents, $khr, $reason): CashMovement {
            $shift = Shift::query()->lockForUpdate()->findOrFail($shift->id);

            if (! $shift->isOpen()) {
                throw new ApiException(ErrorCode::ShiftClosed);
            }

            $movement = CashMovement::query()->create([
                'id' => $id,
                'shift_id' => $shift->id,
                'staff_id' => $context->staff->id,
                'type' => $type,
                'amount_usd_cents' => $usdCents,
                'amount_khr' => $khr,
                'reason' => $reason,
                'occurred_at' => Date::now(),
            ]);

            $this->audit->log('cash_drawer.opened', $movement, $context->staff, [
                'cause' => 'cash_'.$type->value,
                'shift_id' => $shift->id,
                'amount_usd_cents' => $usdCents,
                'amount_khr' => $khr,
                'reason' => $reason,
            ], $context->branch->id);

            return $movement;
        });
    }
}
