<?php

declare(strict_types=1);

namespace App\Actions\Shifts;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Jobs\SendShiftVarianceAlert;
use App\Models\ExchangeRate;
use App\Models\Shift;
use App\Services\Audit\AuditLogger;
use App\Services\Money\ExchangeRate as Rate;
use App\Services\Money\Money;
use App\Services\Pos\PosContext;
use App\Services\Pos\ShiftCash;
use App\Services\Telegram\DailySummaryMessage;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Closes a shift with the cash counted in each currency. The difference from
 * the expected cash is stored per currency and in total (riel at today's rate);
 * a note is required when the total difference is over the threshold.
 * Closing an already closed shift returns it unchanged.
 */
final readonly class CloseShift
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(PosContext $context, Shift $shift, int $countedUsdCents, int $countedKhr, ?string $note): Shift
    {
        // BO-Staff: waiters don't close the shift.
        if (! $context->staff->role->canCloseShift()) {
            throw new ApiException(ErrorCode::Forbidden);
        }

        return DB::transaction(function () use ($context, $shift, $countedUsdCents, $countedKhr, $note): Shift {
            $shift = Shift::query()->lockForUpdate()->findOrFail($shift->id);

            if (! $shift->isOpen()) {
                return $shift;
            }

            $expected = ShiftCash::expected($shift);
            $rate = ExchangeRate::current()->usd_to_khr ?? (int) config('pos.default_usd_to_khr');

            $varianceUsd = $countedUsdCents - $expected['usd_cents'];
            $varianceKhr = $countedKhr - $expected['khr'];
            $varianceTotal = $varianceUsd + Money::khrToUsdCents($varianceKhr, Rate::of($rate));

            $note = $note !== null && trim($note) !== '' ? trim($note) : null;

            if (abs($varianceTotal) > (int) config('pos.variance_note_threshold_usd_cents') && $note === null) {
                throw new ApiException(ErrorCode::VarianceNoteRequired, errors: ['variance_note' => [__('errors.variance_note_required')]]);
            }

            $shift->forceFill([
                'closed_by' => $context->staff->id,
                'closed_at' => Date::now(),
                'expected_cash_usd_cents' => $expected['usd_cents'],
                'expected_cash_khr' => $expected['khr'],
                'counted_cash_usd_cents' => $countedUsdCents,
                'counted_cash_khr' => $countedKhr,
                'variance_usd_cents' => $varianceUsd,
                'variance_khr' => $varianceKhr,
                'variance_total_usd_cents' => $varianceTotal,
                'exchange_rate_snapshot' => $rate,
                'variance_note' => $note,
            ])->save();

            $this->audit->log('shift.closed', $shift, $context->staff, [
                'expected_usd_cents' => $expected['usd_cents'],
                'expected_khr' => $expected['khr'],
                'counted_usd_cents' => $countedUsdCents,
                'counted_khr' => $countedKhr,
                'variance_total_usd_cents' => $varianceTotal,
            ], $context->branch->id);

            if (abs($varianceTotal) >= DailySummaryMessage::VARIANCE_CENTS) {
                SendShiftVarianceAlert::dispatch($shift->id)->afterCommit();
            }

            return $shift;
        });
    }
}
