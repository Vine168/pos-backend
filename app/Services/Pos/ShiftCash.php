<?php

declare(strict_types=1);

namespace App\Services\Pos;

use App\Enums\CashMovementType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Models\Shift;

/**
 * What should be in a shift's drawer, per currency:
 *   opening float
 *   + cash kept from payments (notes received − change given back)
 *   + cash in − cash out (movements)
 *   − cash refunds (dollars, or riel when refunded in riel)
 */
final class ShiftCash
{
    /** @return array{usd_cents: int, khr: int} */
    public static function expected(Shift $shift): array
    {
        $payments = $shift->payments()
            ->where('method', PaymentMethod::Cash)
            ->where('status', PaymentStatus::Confirmed)
            ->selectRaw('coalesce(sum(tendered_usd_cents - change_usd_cents), 0) as usd, coalesce(sum(amount_khr), 0) as khr')
            ->toBase()
            ->first();

        $movements = $shift->cashMovements()
            ->reorder()
            ->selectRaw(
                'coalesce(sum(case when type = ? then amount_usd_cents else -amount_usd_cents end), 0) as usd,
                 coalesce(sum(case when type = ? then amount_khr else -amount_khr end), 0) as khr',
                [CashMovementType::In->value, CashMovementType::In->value],
            )
            ->toBase()
            ->first();

        $refunds = $shift->refunds()
            ->where('method', PaymentMethod::Cash)
            ->selectRaw('coalesce(sum(case when amount_khr = 0 then amount_usd_cents else 0 end), 0) as usd, coalesce(sum(amount_khr), 0) as khr')
            ->toBase()
            ->first();

        return [
            'usd_cents' => $shift->opening_cash_usd_cents + (int) ($payments->usd ?? 0) + (int) ($movements->usd ?? 0) - (int) ($refunds->usd ?? 0),
            'khr' => $shift->opening_cash_khr + (int) ($payments->khr ?? 0) + (int) ($movements->khr ?? 0) - (int) ($refunds->khr ?? 0),
        ];
    }
}
