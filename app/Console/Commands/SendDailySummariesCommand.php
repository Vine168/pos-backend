<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\SendDailySummary;
use App\Models\TelegramSetting;
use App\Services\Telegram\TelegramClient;
use App\Services\Tenancy\TenantContext;
use App\Services\Time\BusinessDay;
use Carbon\CarbonImmutable;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Runs every few minutes (routes/console.php). For each enabled branch whose
 * summary time has passed in its own time zone, claims the business date and
 * queues the summary once.
 */
#[Signature('pos:send-daily-summaries')]
#[Description('Queue the Telegram daily sales summaries that are due')]
final class SendDailySummariesCommand extends Command
{
    public function handle(TenantContext $tenancy, TelegramClient $telegram): int
    {
        if (! $telegram->isConfigured()) {
            return self::SUCCESS;
        }

        /** @var list<array{id: int, tenant_id: int}> $settings */
        $settings = $tenancy->withoutTenancy(fn () => TelegramSetting::query()
            ->where('enabled', true)
            ->whereHas('branch', fn ($q) => $q->where('active', true))
            ->get(['id', 'tenant_id'])
            ->map(fn (TelegramSetting $s): array => ['id' => $s->id, 'tenant_id' => $s->tenant_id])
            ->all());

        $queued = 0;

        foreach ($settings as $row) {
            $queued += $tenancy->run($row['tenant_id'], fn (): int => $this->queueIfDue($row['id']) ? 1 : 0);
        }

        $this->info("Queued {$queued} daily summaries.");

        return self::SUCCESS;
    }

    private function queueIfDue(int $settingId): bool
    {
        $setting = TelegramSetting::query()->with('branch.tenant')->find($settingId);

        if ($setting === null || $setting->branch->tenant->isActive() === false) {
            return false;
        }

        $tz = $setting->branch->effectiveTimezone();
        $cutoff = (string) $setting->branch->business_day_cutoff;
        $now = CarbonImmutable::now($tz);
        $businessDate = BusinessDay::for($now, $tz, $cutoff);

        // When the summary of $businessDate is due: its time on that date, or on the next
        // calendar day when the time is after midnight but before the business day ends.
        [$h, $m] = array_map('intval', explode(':', (string) $setting->daily_summary_time));
        $dueAt = $businessDate->setTimezone($tz)->setTime($h, $m);

        if ($setting->daily_summary_time < $cutoff) {
            $dueAt = $dueAt->addDay();
        }

        $date = $businessDate->toDateString();

        if ($now->lt($dueAt) || $setting->last_summary_for?->toDateString() === $date) {
            return false;
        }

        $claimed = TelegramSetting::query()
            ->whereKey($setting->id)
            ->where(fn ($q) => $q->whereNull('last_summary_for')->orWhereDate('last_summary_for', '<>', $date))
            ->update(['last_summary_for' => $date]);

        if ($claimed === 0) {
            return false;
        }

        SendDailySummary::dispatch($setting->id, $date);

        return true;
    }
}
