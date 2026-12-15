<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\TelegramSetting;
use App\Services\Telegram\DailySummaryMessage;
use App\Services\Telegram\TelegramClient;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends one branch's daily summary. The scheduler claims the date first
 * (last_summary_for) so it is sent once; if every try fails, the claim is
 * released so the next scheduler run tries again.
 */
final class SendDailySummary implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly int $settingId, public readonly string $businessDate) {}

    public function handle(TelegramClient $telegram): void
    {
        $setting = TelegramSetting::query()->with('branch.tenant')->find($this->settingId);

        if ($setting === null || ! $setting->enabled) {
            return;
        }

        $locale = $setting->branch->tenant->locale ?? 'km';
        $telegram->sendMessage($setting->chat_id, DailySummaryMessage::build($setting->branch, $this->businessDate, $locale, $setting));
    }

    public function failed(?Throwable $e): void
    {
        TelegramSetting::query()
            ->whereKey($this->settingId)
            ->whereDate('last_summary_for', $this->businessDate)
            ->update(['last_summary_for' => null]);
    }
}
