<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\SubscriptionInvoiceStatus;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * A platform admin records that a shop paid an invoice (bank transfer, ABA,
 * cash…). Audited; a shop suspended for billing is reactivated when nothing
 * else is overdue.
 */
final readonly class MarkInvoicePaid
{
    public function __construct(
        private TenantContext $tenancy,
        private AuditLogger $audit,
        private UpdateSubscriptionStanding $standing,
    ) {}

    public function handle(SubscriptionInvoice $invoice, User $admin, string $method, ?string $reference, CarbonImmutable $paidAt): SubscriptionInvoice
    {
        return $this->tenancy->run($invoice->tenant_id, fn (): SubscriptionInvoice => DB::transaction(function () use ($invoice, $admin, $method, $reference, $paidAt): SubscriptionInvoice {
            /** @var SubscriptionInvoice $invoice */
            $invoice = SubscriptionInvoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($invoice->status !== SubscriptionInvoiceStatus::Open) {
                throw new InvalidArgumentException('Only an open invoice can be marked paid.');
            }

            $invoice->update([
                'status' => SubscriptionInvoiceStatus::Paid,
                'paid_at' => $paidAt,
                'paid_method' => $method,
                'paid_reference' => $reference,
                'marked_paid_by' => $admin->id,
            ]);

            $this->audit->log('subscription_invoice.marked_paid', $invoice, $admin, [
                'number' => $invoice->number,
                'amount_usd_cents' => $invoice->amount_usd_cents,
                'method' => $method,
                'reference' => $reference,
            ]);

            $this->standing->handle($invoice->subscription);

            return $invoice;
        }));
    }
}
