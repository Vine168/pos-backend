<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\SubscriptionStatus;
use App\Enums\SuspensionReason;
use App\Enums\TenantStatus;
use App\Models\Subscription;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingClock;
use App\Services\Billing\InvoiceIssuer;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The daily billing run for one subscription (safe to repeat): rolls over
 * finished periods (issuing each new period's invoice, ending trials, or
 * cancelling when asked to at period end), then updates the standing.
 */
final readonly class RunBilling
{
    public function __construct(
        private TenantContext $tenancy,
        private UpdateSubscriptionStanding $standing,
        private AuditLogger $audit,
    ) {}

    public function handle(Subscription $subscription, ?CarbonImmutable $today = null): void
    {
        $today ??= BillingClock::today();

        $this->tenancy->run($subscription->tenant_id, function () use ($subscription, $today): void {
            DB::transaction(function () use ($subscription, $today): void {
                /** @var Subscription $subscription */
                $subscription = Subscription::query()->with(['plan', 'tenant'])->lockForUpdate()->findOrFail($subscription->id);

                if ($subscription->status === SubscriptionStatus::Cancelled) {
                    return;
                }

                while (! $today->lt(BillingClock::date($subscription->current_period_end))) {
                    if ($subscription->cancel_at_period_end) {
                        $subscription->update(['status' => SubscriptionStatus::Cancelled, 'cancelled_at' => now()]);
                        $this->audit->log('subscription.cancelled', $subscription);

                        if ($subscription->tenant->status === TenantStatus::Active || $subscription->tenant->isSuspendedForBilling()) {
                            $subscription->tenant->suspend(SuspensionReason::Cancelled);
                        }

                        return;
                    }

                    $start = BillingClock::date($subscription->current_period_end);
                    $end = $subscription->plan->periodEnd($start);

                    $subscription->update([
                        'current_period_start' => $start->toDateString(),
                        'current_period_end' => $end->toDateString(),
                    ]);

                    // Dated on the period start (also when a run was missed), so due dates never drift.
                    InvoiceIssuer::issue($subscription, $start, $end, $start);
                }

                $this->standing->handle($subscription, $today);
            });
        });
    }
}
