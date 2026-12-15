<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\SubscriptionStatus;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\Tenant;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingClock;
use App\Services\Billing\InvoiceIssuer;
use App\Services\Billing\ModuleAddons;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Puts a shop on a plan: a trial first if the plan has one, otherwise the first
 * period starts today and its invoice is issued. The shop's modules become the plan's.
 */
final readonly class StartSubscription
{
    public function __construct(private TenantContext $tenancy, private AuditLogger $audit) {}

    public function handle(Tenant $tenant, Plan $plan): Subscription
    {
        return $this->tenancy->run($tenant->id, fn (): Subscription => DB::transaction(function () use ($tenant, $plan): Subscription {
            if (Subscription::query()->exists()) {
                throw new InvalidArgumentException('The shop already has a subscription: change its plan instead.');
            }

            $today = BillingClock::today();
            $trial = $plan->trial_days > 0;
            $end = $trial ? $today->addDays($plan->trial_days) : $plan->periodEnd($today);

            $subscription = Subscription::query()->create([
                'plan_id' => $plan->id,
                'status' => $trial ? SubscriptionStatus::Trialing : SubscriptionStatus::Active,
                'current_period_start' => $today->toDateString(),
                'current_period_end' => $end->toDateString(),
                'trial_ends_at' => $trial ? $end->toDateString() : null,
            ]);
            $subscription->setRelation('plan', $plan);

            $addons = app(ModuleAddons::class)->of($tenant, $plan);
            $tenant->update(['modules' => ModuleAddons::modulesFor($plan, $addons), 'addon_modules' => $addons]);

            if (! $trial) {
                InvoiceIssuer::issue($subscription, $today, $end, $today);
            }

            $this->audit->log('subscription.started', $subscription, auth()->user(), ['plan' => $plan->code]);

            return $subscription;
        }));
    }
}
