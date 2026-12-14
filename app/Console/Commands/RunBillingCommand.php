<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Billing\RunBilling;
use App\Models\Subscription;
use App\Services\Billing\BillingClock;
use App\Services\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Throwable;

/** Daily: renew periods, issue invoices, mark past due, suspend after the grace period. */
final class RunBillingCommand extends Command
{
    protected $signature = 'pos:run-billing {--date= : Billing day (YYYY-MM-DD), for catching up or testing}';

    protected $description = 'Issue subscription invoices and update past-due / suspended shops';

    public function handle(RunBilling $billing, TenantContext $tenancy): int
    {
        $today = $this->option('date') !== null ? BillingClock::date($this->option('date')) : BillingClock::today();
        $failed = 0;

        $ids = $tenancy->withoutTenancy(fn () => Subscription::query()->where('status', '!=', 'cancelled')->orderBy('id')->pluck('id')->all());

        foreach ($ids as $id) {
            $subscription = $tenancy->withoutTenancy(fn () => Subscription::query()->find($id));

            if ($subscription === null) {
                continue;
            }

            try {
                $billing->handle($subscription, $today);
            } catch (Throwable $e) {
                $failed++;
                report($e);
                $this->error("Subscription {$id}: {$e->getMessage()}");
            }
        }

        $this->info(sprintf('Billing for %s: %d subscription(s), %d failed.', $today->toDateString(), count($ids), $failed));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
