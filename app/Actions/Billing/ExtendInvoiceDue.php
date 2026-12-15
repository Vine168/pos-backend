<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\SubscriptionInvoiceStatus;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingClock;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Admin "Extend due date" (the board's "extend grace"): an open invoice is due
 * 1–30 days later. The shop's standing is worked out again at once, so a shop
 * suspended for that invoice can sell again. Audited, with a reason.
 */
final readonly class ExtendInvoiceDue
{
    public const int MAX_DAYS = 30;

    public function __construct(
        private TenantContext $tenancy,
        private AuditLogger $audit,
        private UpdateSubscriptionStanding $standing,
    ) {}

    public function handle(SubscriptionInvoice $invoice, int $days, string $reason, User $admin): SubscriptionInvoice
    {
        if ($days < 1 || $days > self::MAX_DAYS) {
            throw new InvalidArgumentException('A due date is moved by 1 to '.self::MAX_DAYS.' days.');
        }

        return $this->tenancy->run($invoice->tenant_id, fn (): SubscriptionInvoice => DB::transaction(function () use ($invoice, $days, $reason, $admin): SubscriptionInvoice {
            /** @var SubscriptionInvoice $invoice */
            $invoice = SubscriptionInvoice::query()->with('subscription.tenant')->lockForUpdate()->findOrFail($invoice->id);

            if ($invoice->status !== SubscriptionInvoiceStatus::Open) {
                throw new InvalidArgumentException('Only an unpaid invoice can have its due date moved.');
            }

            // From the later of the due date and today, so an old overdue invoice gets real extra days.
            $from = BillingClock::date($invoice->due_on);
            $base = $from->lt(BillingClock::today()) ? BillingClock::today() : $from;
            $to = $base->addDays($days);

            $invoice->update(['due_on' => $to->toDateString()]);
            $this->audit->log('subscription_invoice.due_extended', $invoice, $admin, [
                'number' => $invoice->number, 'days' => $days, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'reason' => $reason,
            ]);
            $this->standing->handle($invoice->subscription);

            return $invoice;
        }));
    }
}
