<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Billing\SendInvoiceReminder;
use App\Enums\SubscriptionInvoiceStatus;
use App\Models\SubscriptionInvoice;
use App\Services\Billing\BillingClock;
use App\Services\Tenancy\TenantContext;
use Illuminate\Console\Command;
use RuntimeException;
use Throwable;

/**
 * Admin-Subscriptions automatic reminders: an unpaid invoice is reminded on the
 * shop's Telegram chats the days after its due date set in
 * billing.reminder_days (1, 3 and 7 by default), at most once a day. Shops
 * without a Telegram chat are skipped (Remind by hand still works).
 */
class SendInvoiceRemindersCommand extends Command
{
    protected $signature = 'pos:send-invoice-reminders {--date= : Billing day (YYYY-MM-DD), for testing}';

    protected $description = 'Remind shops of overdue subscription invoices on Telegram';

    public function handle(SendInvoiceReminder $reminder, TenantContext $tenancy): int
    {
        $today = $this->option('date') !== null ? BillingClock::date((string) $this->option('date')) : BillingClock::today();
        $days = array_map(intval(...), (array) config('billing.reminder_days'));
        $sent = 0;
        $skipped = 0;

        $invoices = $tenancy->withoutTenancy(fn () => SubscriptionInvoice::query()->with('tenant')
            ->where('status', SubscriptionInvoiceStatus::Open)
            ->whereDate('due_on', '<', $today->toDateString())
            ->orderBy('id')
            ->get());

        foreach ($invoices as $invoice) {
            $overdue = (int) BillingClock::date($invoice->due_on)->diffInDays($today);
            $remindedToday = $invoice->reminded_at?->copy()->setTimezone((string) config('billing.timezone'))->toDateString() === $today->toDateString();

            if (! in_array($overdue, $days, true) || $remindedToday) {
                continue;
            }

            try {
                $reminder->handle($invoice);
                $sent++;
            } catch (RuntimeException) {
                $skipped++;
            } catch (Throwable $e) {
                report($e);
                $skipped++;
            }
        }

        $this->info("Reminders: {$sent} sent, {$skipped} skipped.");

        return self::SUCCESS;
    }
}
