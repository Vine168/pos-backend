<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Payments\ApplyGatewayResult;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\Payments\Gateways\FakeGateway;
use App\Services\Tenancy\TenantContext;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Development helper: pretend the customer paid (or the bank refused) a KHQR
 * payment made with the fake gateway, then apply it like a status check would.
 */
#[Signature('pos:fake-pay {payment=latest : Payment id, or "latest" for the newest pending one} {--fail : Refuse instead of pay}')]
#[Description('Settle a pending fake-gateway KHQR payment (development only)')]
final class FakePayCommand extends Command
{
    public function handle(TenantContext $tenancy, FakeGateway $gateway, ApplyGatewayResult $apply): int
    {
        if (app()->isProduction()) {
            $this->error('Not available in production.');

            return self::FAILURE;
        }

        $id = (string) $this->argument('payment');
        /** @var Payment|null $payment */
        $payment = $tenancy->withoutTenancy(fn () => $id === 'latest'
            ? Payment::query()->where('provider', FakeGateway::NAME)->where('status', PaymentStatus::Pending)->latest()->first()
            : Payment::query()->find($id));

        if ($payment === null || $payment->provider !== FakeGateway::NAME || $payment->provider_ref === null) {
            $this->error('No fake-gateway payment with that id.');

            return self::FAILURE;
        }

        FakeGateway::settle($payment->provider_ref, $this->option('fail') ? PaymentStatus::Failed : PaymentStatus::Confirmed);

        $payment = $tenancy->run($payment->tenant_id, fn () => $apply->handle($payment->id, $gateway->checkStatus($payment), 'status_check'));
        $this->info("Payment {$payment->id} is now {$payment->status->value}.");

        return self::SUCCESS;
    }
}
