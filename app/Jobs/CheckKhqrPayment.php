<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Actions\Payments\ApplyGatewayResult;
use App\Enums\PaymentStatus;
use App\Models\Payment;
use App\Services\Payments\GatewayException;
use App\Services\Payments\GatewayResult;
use App\Services\Payments\PaymentGateways;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Date;

/**
 * Asks the provider about a pending KHQR payment until it is final, in case
 * the webhook never arrives. Re-queues itself every poll interval; once the QR
 * has expired (plus one last check) the payment is marked expired. Runs for
 * the tenant that dispatched it (TenantContext travels with the job).
 */
final class CheckKhqrPayment implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $paymentId, public readonly int $attempt = 1) {}

    public function handle(PaymentGateways $gateways, ApplyGatewayResult $apply): void
    {
        $payment = Payment::query()->find($this->paymentId);

        if ($payment === null || $payment->status !== PaymentStatus::Pending || $payment->provider === null) {
            return;
        }

        $gateway = $gateways->get($payment->provider);

        if ($gateway === null) {
            return;
        }

        try {
            $result = $gateway->checkStatus($payment);
        } catch (GatewayException) {
            $result = new GatewayResult((string) $payment->provider_ref, PaymentStatus::Pending, raw: ['error' => 'provider_unreachable']);
        }

        $expired = $payment->expires_at !== null && $payment->expires_at->isPast();

        if ($result->status === PaymentStatus::Pending && $expired) {
            $result = new GatewayResult((string) $payment->provider_ref, PaymentStatus::Expired, raw: $result->raw);
        }

        $payment = $apply->handle($payment->id, $result, $result->status === PaymentStatus::Expired ? 'expiry' : 'status_check');

        if ($payment->status === PaymentStatus::Pending && $this->attempt < self::maxAttempts()) {
            self::dispatch($payment->id, $this->attempt + 1)->delay(Date::now()->addSeconds((int) config('payments.poll_interval_seconds')));
        }
    }

    /** Enough polls to cover the QR lifetime, plus a margin. */
    public static function maxAttempts(): int
    {
        $interval = max(1, (int) config('payments.poll_interval_seconds'));

        return (int) ceil((int) config('payments.khqr_ttl_minutes') * 60 / $interval) + 5;
    }
}
