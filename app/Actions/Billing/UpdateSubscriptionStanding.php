<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\SuspensionReason;
use App\Enums\TenantStatus;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingClock;
use Carbon\CarbonImmutable;

/**
 * Sets a subscription's standing from its open invoices: none overdue → active
 * (and a shop suspended for billing is reactivated); overdue → past_due; overdue
 * for more than the grace period → suspended (the shop with it). Call inside the
 * subscription's tenant context.
 */
final readonly class UpdateSubscriptionStanding
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(Subscription $subscription, ?CarbonImmutable $today = null): void
    {
        if ($subscription->status === SubscriptionStatus::Cancelled) {
            return;
        }

        $today ??= BillingClock::today();
        $tenant = $subscription->tenant;

        $oldestDue = SubscriptionInvoice::query()
            ->where('subscription_id', $subscription->id)
            ->where('status', SubscriptionInvoiceStatus::Open)
            ->whereDate('due_on', '<', $today->toDateString())
            ->min('due_on');

        $status = match (true) {
            $oldestDue === null => $subscription->trial_ends_at !== null && $today->lt(BillingClock::date($subscription->trial_ends_at)) ? SubscriptionStatus::Trialing : SubscriptionStatus::Active,
            BillingClock::date($oldestDue)->addDays(max(0, (int) config('billing.grace_days')))->lt($today) => SubscriptionStatus::Suspended,
            default => SubscriptionStatus::PastDue,
        };

        if ($status !== $subscription->status) {
            $this->audit->log('subscription.'.$status->value, $subscription, data: ['from' => $subscription->status->value]);
            $subscription->update(['status' => $status]);
        }

        if ($status === SubscriptionStatus::Suspended && $tenant->status === TenantStatus::Active) {
            $tenant->suspend(SuspensionReason::Billing);
        } elseif ($status !== SubscriptionStatus::Suspended && $tenant->isSuspendedForBilling()) {
            $tenant->reactivate();
        }
    }
}
