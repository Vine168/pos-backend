<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\Subscription;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingClock;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Admin-Client "Extend trial": a trialing shop gets 1–30 more free days. The
 * first invoice moves with the trial end. Audited, with a reason.
 */
final readonly class ExtendTrial
{
    public const int MAX_DAYS = 30;

    public function __construct(private TenantContext $tenancy, private AuditLogger $audit) {}

    public function handle(Subscription $subscription, int $days, string $reason, User $admin): Subscription
    {
        if ($days < 1 || $days > self::MAX_DAYS) {
            throw new InvalidArgumentException('A trial is extended by 1 to '.self::MAX_DAYS.' days.');
        }

        return $this->tenancy->run($subscription->tenant_id, fn (): Subscription => DB::transaction(function () use ($subscription, $days, $reason, $admin): Subscription {
            /** @var Subscription $subscription */
            $subscription = Subscription::query()->lockForUpdate()->findOrFail($subscription->id);

            if ($subscription->status !== SubscriptionStatus::Trialing || $subscription->trial_ends_at === null) {
                throw new InvalidArgumentException('Only a subscription in its trial can have the trial extended.');
            }

            $from = BillingClock::date($subscription->trial_ends_at);
            $to = $from->addDays($days);

            $subscription->update([
                'trial_ends_at' => $to->toDateString(),
                'current_period_end' => $to->toDateString(),
            ]);
            $this->audit->log('subscription.trial_extended', $subscription, $admin, [
                'days' => $days, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'reason' => $reason,
            ]);

            return $subscription;
        }));
    }
}
