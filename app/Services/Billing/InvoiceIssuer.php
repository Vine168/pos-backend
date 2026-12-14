<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Issues the invoice of a billing period at the plan's current price. Once per
 * period (unique subscription + period start); free plans get no invoice.
 */
final class InvoiceIssuer
{
    public static function issue(Subscription $subscription, CarbonImmutable $periodStart, CarbonImmutable $periodEnd, CarbonImmutable $today): ?SubscriptionInvoice
    {
        $plan = $subscription->plan;

        if ($plan->price_usd_cents <= 0) {
            return null;
        }

        $existing = SubscriptionInvoice::query()
            ->where('subscription_id', $subscription->id)
            ->whereDate('period_start', $periodStart->toDateString())
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $number = (int) DB::selectOne("select nextval('subscription_invoice_number_seq') as n")->n;

        return SubscriptionInvoice::query()->create([
            'subscription_id' => $subscription->id,
            'plan_id' => $plan->id,
            'number' => sprintf('SUB-%06d', $number),
            'plan_name' => $plan->name,
            'period_start' => $periodStart->toDateString(),
            'period_end' => $periodEnd->toDateString(),
            'amount_usd_cents' => $plan->price_usd_cents,
            'issued_on' => $today->toDateString(),
            'due_on' => $today->addDays(max(0, (int) config('billing.invoice_due_days')))->toDateString(),
        ]);
    }
}
