<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Actions\Stock\DeductStockForOrder;
use App\Enums\Currency;
use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Events\OrderUpdated;
use App\Events\PaymentConfirmed;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\Audit\AuditLogger;
use App\Services\Payments\GatewayResult;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * The only way a provider-backed payment changes status: from a verified
 * webhook or from the server asking the provider. Safe to call many times
 * (webhook retries, polling) — a confirmed payment is never applied twice.
 *
 * - Confirmed: checks the amount and currency against the charge, then credits
 *   the order (paid once covered). Money received after the QR expired, or on
 *   an order already paid/voided, is still recorded and flagged in the audit log.
 * - Failed / expired: only a pending payment moves; a later confirmation wins.
 */
final readonly class ApplyGatewayResult
{
    public function __construct(
        private AuditLogger $audit,
        private DeductStockForOrder $stock,
    ) {}

    /** @param  string  $source  where the result came from: webhook | status_check | expiry */
    public function handle(string $paymentId, GatewayResult $result, string $source): Payment
    {
        return DB::transaction(function () use ($paymentId, $result, $source): Payment {
            $payment = Payment::query()->lockForUpdate()->findOrFail($paymentId);

            PaymentEvent::query()->create([
                'payment_id' => $payment->id,
                'type' => $source,
                'payload' => ['status' => $result->status->value, 'amount' => $result->amount, 'currency' => $result->currency?->value, 'raw' => $result->raw],
            ]);

            if ($payment->isConfirmed() || $result->status === PaymentStatus::Pending) {
                return $payment;
            }

            if ($result->status !== PaymentStatus::Confirmed) {
                if ($payment->status === PaymentStatus::Pending) {
                    $payment->forceFill([
                        'status' => $result->status,
                        'failed_at' => Date::now(),
                    ])->save();
                }

                return $payment;
            }

            if (! $this->amountMatches($payment, $result)) {
                PaymentEvent::query()->create(['payment_id' => $payment->id, 'type' => 'amount_mismatch', 'payload' => ['expected' => $this->expectedAmount($payment), 'currency' => $payment->currency]]);
                $payment->forceFill(['status' => PaymentStatus::Failed, 'failed_at' => Date::now()])->save();
                $this->audit->log('payment.amount_mismatch', $payment, data: [
                    'expected' => $this->expectedAmount($payment),
                    'reported' => $result->amount,
                    'currency' => $result->currency?->value,
                ], branchId: (int) Order::query()->whereKey($payment->order_id)->value('branch_id'));

                return $payment;
            }

            return $this->confirm($payment);
        });
    }

    private function confirm(Payment $payment): Payment
    {
        $order = Order::query()->lockForUpdate()->findOrFail($payment->order_id);
        $wasLate = $payment->status !== PaymentStatus::Pending;
        $wasClosed = $order->status !== OrderStatus::Open && $order->status !== OrderStatus::Sent;

        $payment->forceFill([
            'status' => PaymentStatus::Confirmed,
            'confirmed_at' => Date::now(),
            'failed_at' => null,
        ])->save();

        PaymentEvent::query()->create(['payment_id' => $payment->id, 'type' => 'confirmed', 'payload' => ['source' => 'provider']]);

        $order->paid_usd_cents += $payment->amount_usd_cents;

        if (! $wasClosed && $order->paid_usd_cents >= $order->total_usd_cents) {
            $order->status = OrderStatus::Paid;
            $order->paid_at = Date::now();
        }

        $order->save();

        if (! $wasClosed && $order->status === OrderStatus::Paid) {
            $this->stock->handle($order);
        }

        if ($wasLate || $wasClosed) {
            // Money arrived for a QR that had expired, or for an order already paid or voided: a person must sort it out.
            $this->audit->log('payment.received_needs_review', $payment, data: [
                'order_status' => $order->status->value,
                'payment_was' => $wasLate ? 'expired_or_failed' : 'pending',
                'amount_usd_cents' => $payment->amount_usd_cents,
            ], branchId: $order->branch_id);
        }

        $payment->setRelation('order', $order);

        event(PaymentConfirmed::for($payment, $order));
        event(OrderUpdated::for($order));

        return $payment;
    }

    private function amountMatches(Payment $payment, GatewayResult $result): bool
    {
        if ($result->currency !== null && $result->currency->value !== $payment->currency) {
            return false;
        }

        return $result->amount === null || $result->amount === $this->expectedAmount($payment);
    }

    private function expectedAmount(Payment $payment): int
    {
        return $payment->currency === Currency::Khr->value ? $payment->amount_khr : $payment->amount_usd_cents;
    }
}
