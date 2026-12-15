<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Shift;
use App\Models\TelegramSetting;
use App\Services\Money\MoneyFormatter;
use App\Services\Telegram\DailySummaryMessage;
use App\Services\Telegram\TelegramClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * BO-Settings › Telegram: "Shift variances over $1 — also sent the moment a
 * shift closes". Runs for the tenant that dispatched it.
 */
final class SendShiftVarianceAlert implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly string $shiftId) {}

    public function handle(TelegramClient $telegram): void
    {
        $shift = Shift::query()->with(['branch.tenant', 'device:id,name', 'closer:id,name'])->find($this->shiftId);

        if ($shift === null || abs((int) $shift->variance_total_usd_cents) < DailySummaryMessage::VARIANCE_CENTS || ! $telegram->isConfigured()) {
            return;
        }

        $setting = TelegramSetting::query()->where('branch_id', $shift->branch_id)->where('enabled', true)->first();

        if ($setting === null || ! $setting->includes('variances')) {
            return;
        }

        $locale = $shift->branch->tenant->locale ?? 'km';
        $e = fn (string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');

        $telegram->sendMessage($setting->chat_id, implode("\n", array_filter([
            '<b>'.$e($shift->branch->tenant->name.' — '.$shift->branch->name).'</b>',
            $e(__('telegram.shift_closed', ['staff' => $shift->closer->name ?? '—', 'device' => $shift->device->name ?? '—'], $locale)),
            $e(__('telegram.cash_difference', ['amount' => MoneyFormatter::usd((int) $shift->variance_total_usd_cents)], $locale)),
            $shift->variance_note !== null ? $e('“'.$shift->variance_note.'”') : null,
        ])));
    }
}
