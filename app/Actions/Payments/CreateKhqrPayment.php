<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Data\Pos\PaymentInput;
use App\Data\Pos\SavedPayment;
use App\Enums\Currency;
use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Jobs\CheckKhqrPayment;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\Money\Money;
use App\Services\Payments\GatewayException;
use App\Services\Payments\KhqrRequest;
use App\Services\Payments\PaymentGateways;
use App\Services\Pos\ClientIds;
use App\Services\Pos\PosContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Starts a KHQR payment for what is left to pay on an order: a pending payment
 * with a QR code from the gateway. The POS shows the code and waits for
 * PaymentConfirmed (websocket) or polls GET /payments/{id}; meanwhile the
 * server polls the provider (CheckKhqrPayment) and accepts its webhook.
 * Nothing is credited to the order until the provider confirms.
 */
final readonly class CreateKhqrPayment
{
    public function __construct(private PaymentGateways $gateways) {}

    public function handle(PosContext $context, Order $order, PaymentInput $input): SavedPayment
    {
        $existing = Payment::query()->find($input->id);

        if ($existing !== null) {
            return $existing->order_id === $order->id ? new SavedPayment($existing, false) : throw new ApiException(ErrorCode::IdConflict);
        }

        ClientIds::assertFree(Payment::class, $input->id);
        $gateway = $this->gateways->khqr();
        $expiresAt = CarbonImmutable::now()->addMinutes((int) config('payments.khqr_ttl_minutes'));

        $payment = DB::transaction(function () use ($context, $order, $input, $gateway, $expiresAt): Payment {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (in_array($order->status, [OrderStatus::Voided, OrderStatus::Refunded], true)) {
                throw new ApiException(ErrorCode::OrderClosed);
            }

            $due = $order->dueUsdCents();

            if ($order->status === OrderStatus::Paid || $due === 0) {
                throw new ApiException(ErrorCode::OrderAlreadyPaid);
            }

            $exactKhr = Money::usdCentsToKhr($due, $order->rate());
            $inRiel = $input->currency === Currency::Khr;

            $payment = Payment::query()->create([
                'id' => $input->id,
                'order_id' => $order->id,
                'shift_id' => $context->openShift()?->id,
                'device_id' => $context->device->id,
                'staff_id' => $context->staff->id,
                'method' => PaymentMethod::Khqr,
                'status' => PaymentStatus::Pending,
                'amount_usd_cents' => $due,
                'amount_khr' => $inRiel ? $order->khrRounding()->apply($exactKhr) : 0,
                'rounding_khr' => $inRiel ? $order->khrRounding()->apply($exactKhr) - $exactKhr : 0,
                'exchange_rate_snapshot' => $order->exchange_rate_snapshot,
                'currency' => $input->currency->value,
                'provider' => $gateway->name(),
                'expires_at' => $expiresAt,
            ]);

            PaymentEvent::query()->create(['payment_id' => $payment->id, 'type' => 'created', 'payload' => ['staff_id' => $context->staff->id]]);
            $payment->setRelation('order', $order);

            return $payment;
        });

        try {
            $charge = $gateway->createKhqr(new KhqrRequest(
                paymentId: $payment->id,
                amount: $payment->currency === Currency::Khr->value ? $payment->amount_khr : $payment->amount_usd_cents,
                currency: Currency::from($payment->currency),
                expiresAt: $expiresAt,
                merchantName: $context->branch->tenant->name,
                billNumber: $payment->order->displayNumber(),
            ));
        } catch (GatewayException $e) {
            $payment->forceFill(['status' => PaymentStatus::Failed, 'failed_at' => Date::now()])->save();
            PaymentEvent::query()->create(['payment_id' => $payment->id, 'type' => 'provider_error', 'payload' => ['message' => $e->getMessage()]]);

            throw new ApiException(ErrorCode::PaymentGatewayError, previous: $e);
        }

        $payment->forceFill([
            'provider_ref' => $charge->providerRef,
            'qr_payload' => $charge->qrPayload,
            'expires_at' => $charge->expiresAt ?? $expiresAt,
        ])->save();

        PaymentEvent::query()->create(['payment_id' => $payment->id, 'type' => 'provider_created', 'payload' => $charge->raw]);

        CheckKhqrPayment::dispatch($payment->id)->delay(now()->addSeconds((int) config('payments.poll_interval_seconds')));

        return new SavedPayment($payment, true);
    }
}
