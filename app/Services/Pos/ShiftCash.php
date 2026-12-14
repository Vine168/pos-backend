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
 *
 * @phpstan-type Amount array{usd_cents: int, khr: int}
 * @phpstan-type Summary array{
 *     cash_sales: Amount,
 *     cash_refunds: Amount,
 *     cash_in: Amount,
 *     cash_out: Amount,
 *     other_payments: list<array{method: string, usd_cents: int, count: int}>,
 *     orders: int,
 * }
 */
final class ShiftCash
{
    /** @return Amount */
    public static function expected(Shift $shift): array
    {
        return self::expectedFrom($shift, self::summary($shift));
    }

    /**
     * @param  Summary  $summary
     * @return Amount
     */
    public static function expectedFrom(Shift $shift, array $summary): array
    {
        $total = static fn (string $currency): int => $summary['cash_sales'][$currency]
            + $summary['cash_in'][$currency]
            - $summary['cash_out'][$currency]
            - $summary['cash_refunds'][$currency];

        return [
            'usd_cents' => $shift->opening_cash_usd_cents + $total('usd_cents'),
            'khr' => $shift->opening_cash_khr + $total('khr'),
        ];
    }

    /**
     * The drawer's movements by kind, for the close-shift screen and report.
     *
     * @return Summary
     */
    public static function summary(Shift $shift): array
    {
        $sales = $shift->payments()
            ->where('method', PaymentMethod::Cash)
            ->where('status', PaymentStatus::Confirmed)
            ->selectRaw('coalesce(sum(tendered_usd_cents - change_usd_cents), 0) as usd, coalesce(sum(amount_khr), 0) as khr')
            ->toBase()
            ->first();

        $movements = $shift->cashMovements()
            ->reorder()
            ->selectRaw(
                'coalesce(sum(case when type = ? then amount_usd_cents else 0 end), 0) as in_usd,
                 coalesce(sum(case when type = ? then amount_khr else 0 end), 0) as in_khr,
                 coalesce(sum(case when type = ? then 0 else amount_usd_cents end), 0) as out_usd,
                 coalesce(sum(case when type = ? then 0 else amount_khr end), 0) as out_khr',
                array_fill(0, 4, CashMovementType::In->value),
            )
            ->toBase()
            ->first();

        $refunds = $shift->refunds()
            ->where('method', PaymentMethod::Cash)
            ->selectRaw('coalesce(sum(case when amount_khr = 0 then amount_usd_cents else 0 end), 0) as usd, coalesce(sum(amount_khr), 0) as khr')
            ->toBase()
            ->first();

        $other = $shift->payments()
            ->where('method', '!=', PaymentMethod::Cash)
            ->where('status', PaymentStatus::Confirmed)
            ->groupBy('method')
            ->orderBy('method')
            ->selectRaw('method, coalesce(sum(amount_usd_cents), 0) as usd, count(*) as n')
            ->toBase()
            ->get()
            ->map(fn (object $row): array => [
                'method' => (string) $row->method,
                'usd_cents' => (int) $row->usd,
                'count' => (int) $row->n,
            ])
            ->values()
            ->all();

        $orders = $shift->payments()
            ->where('status', PaymentStatus::Confirmed)
            ->distinct()
            ->count('order_id');

        return [
            'cash_sales' => ['usd_cents' => (int) ($sales->usd ?? 0), 'khr' => (int) ($sales->khr ?? 0)],
            'cash_refunds' => ['usd_cents' => (int) ($refunds->usd ?? 0), 'khr' => (int) ($refunds->khr ?? 0)],
            'cash_in' => ['usd_cents' => (int) ($movements->in_usd ?? 0), 'khr' => (int) ($movements->in_khr ?? 0)],
            'cash_out' => ['usd_cents' => (int) ($movements->out_usd ?? 0), 'khr' => (int) ($movements->out_khr ?? 0)],
            'other_payments' => $other,
            'orders' => $orders,
        ];
    }
}
