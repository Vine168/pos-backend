<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Models\Plan;
use App\Models\Subscription;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Moves a shop to another plan. Modules and limits change now; the new price
 * applies from the next invoice (no proration).
 */
final readonly class ChangePlan
{
    public function __construct(private TenantContext $tenancy, private AuditLogger $audit) {}

    public function handle(Subscription $subscription, Plan $plan): Subscription
    {
        return $this->tenancy->run($subscription->tenant_id, fn (): Subscription => DB::transaction(function () use ($subscription, $plan): Subscription {
            $from = $subscription->plan->code;

            $subscription->update(['plan_id' => $plan->id]);
            $subscription->setRelation('plan', $plan);
            $subscription->tenant->update(['modules' => $plan->moduleValues()]);

            $this->audit->log('subscription.plan_changed', $subscription, auth()->user(), ['from' => $from, 'to' => $plan->code]);

            return $subscription;
        }));
    }
}
