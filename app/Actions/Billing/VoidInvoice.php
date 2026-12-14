<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\SubscriptionInvoiceStatus;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/** A platform admin cancels an open invoice (e.g. a goodwill month). Audited, with a reason. */
final readonly class VoidInvoice
{
    public function __construct(
        private TenantContext $tenancy,
        private AuditLogger $audit,
        private UpdateSubscriptionStanding $standing,
    ) {}

    public function handle(SubscriptionInvoice $invoice, User $admin, string $reason): SubscriptionInvoice
    {
        return $this->tenancy->run($invoice->tenant_id, fn (): SubscriptionInvoice => DB::transaction(function () use ($invoice, $admin, $reason): SubscriptionInvoice {
            /** @var SubscriptionInvoice $invoice */
            $invoice = SubscriptionInvoice::query()->lockForUpdate()->findOrFail($invoice->id);

            if ($invoice->status !== SubscriptionInvoiceStatus::Open) {
                throw new InvalidArgumentException('Only an open invoice can be voided.');
            }

            $invoice->update(['status' => SubscriptionInvoiceStatus::Void, 'voided_at' => now(), 'notes' => $reason]);
            $this->audit->log('subscription_invoice.voided', $invoice, $admin, ['number' => $invoice->number, 'reason' => $reason]);
            $this->standing->handle($invoice->subscription);

            return $invoice;
        }));
    }
}
