<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\SubscriptionInvoiceStatus;
use App\Models\SubscriptionInvoice;
use App\Models\TelegramSetting;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingClock;
use App\Services\Money\MoneyFormatter;
use App\Services\Telegram\TelegramClient;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Date;
use RuntimeException;

/**
 * Admin-Subscriptions "Remind": tells the shop on its Telegram chats that an
 * invoice is waiting, with how to pay. Only for unpaid invoices.
 */
final readonly class SendInvoiceReminder
{
    public function __construct(private TenantContext $tenancy, private TelegramClient $telegram, private AuditLogger $audit) {}

    /** @return int chats the reminder went to */
    public function handle(SubscriptionInvoice $invoice, ?User $by = null): int
    {
        if ($invoice->status !== SubscriptionInvoiceStatus::Open) {
            throw new RuntimeException(__('admin.invoices.not_open'));
        }

        return $this->tenancy->run($invoice->tenant_id, function () use ($invoice, $by): int {
            $chats = TelegramSetting::query()->where('enabled', true)->pluck('chat_id')->unique()->values();

            if ($chats->isEmpty()) {
                throw new RuntimeException(__('admin.invoices.no_chat'));
            }

            $locale = $invoice->tenant->locale;
            $days = (int) BillingClock::date($invoice->due_on)->diffInDays(BillingClock::today(), false);
            $lines = [
                '<b>'.e(__('admin.reminder.title', ['shop' => $invoice->tenant->name], $locale)).'</b>',
                e(__($days > 0 ? 'admin.reminder.overdue' : 'admin.reminder.due', [
                    'number' => $invoice->number,
                    'amount' => MoneyFormatter::usd($invoice->amount_usd_cents),
                    'date' => $invoice->due_on->translatedFormat('j M Y'),
                    'days' => $days,
                ], $locale)),
            ];
            if (filled(config('billing.payment_instructions'))) {
                $lines[] = e(__('admin.reminder.how', ['how' => (string) config('billing.payment_instructions')], $locale));
            }

            foreach ($chats as $chat) {
                $this->telegram->sendMessage((string) $chat, implode("\n", $lines));
            }

            $invoice->forceFill(['reminded_at' => Date::now(), 'reminders_sent' => $invoice->reminders_sent + 1])->save();
            $this->audit->log('invoice.reminded', $invoice, $by, ['chats' => $chats->count()]);

            return $chats->count();
        });
    }
}
