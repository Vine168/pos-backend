<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Actions\Stock\DeductStockForOrder;
use App\Data\Pos\PaymentInput;
use App\Data\Pos\SavedPayment;
use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Events\OrderUpdated;
use App\Events\PaymentConfirmed;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\Payment;
use App\Models\PaymentEvent;
use App\Services\Money\CashSettlement;
use App\Services\Money\CashTender;
use App\Services\Pos\ClientIds;
use App\Services\Pos\PosContext;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Records a payment the server can confirm on the spot: cash at the counter,
 * or card / other taken on an external terminal. KHQR goes through a payment
 * gateway (Phase 3) and is confirmed only by the provider.
 *
 * Idempotent by the POS-generated payment id. The order row is locked so two
 * devices cannot over-pay it; the order becomes paid once payments cover the total.
 */
final readonly class RecordPayment
{
    public function __construct(private DeductStockForOrder $stock) {}

    public function handle(PosContext $context, Order $order, PaymentInput $input): SavedPayment
    {
        try {
            return $this->record($context, $order, $input);
        } catch (UniqueConstraintViolationException) {
            return $this->record($context, $order, $input);
        }
    }

    private function record(PosContext $context, Order $order, PaymentInput $input): SavedPayment
    {
        $existing = Payment::query()->find($input->id);

        if ($existing !== null) {
            return $existing->order_id === $order->id
                ? new SavedPayment($existing, false)
                : throw new ApiException(ErrorCode::IdConflict);
        }

        ClientIds::assertFree(Payment::class, $input->id);

        if (! in_array($input->method, [PaymentMethod::Cash, PaymentMethod::Card, PaymentMethod::Other], true)) {
            throw new ApiException(ErrorCode::PaymentMethodNotSupported);
        }

        return DB::transaction(function () use ($context, $order, $input): SavedPayment {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if (in_array($order->status, [OrderStatus::Voided, OrderStatus::Refunded], true)) {
                throw new ApiException(ErrorCode::OrderClosed);
            }

            if ($order->status === OrderStatus::Paid) {
                throw new ApiException(ErrorCode::OrderAlreadyPaid);
            }

            $shift = $input->method === PaymentMethod::Cash ? $context->requireOpenShift() : $context->openShift();
            $due = $order->dueUsdCents();

            $payment = new Payment([
                'id' => $input->id,
                'order_id' => $order->id,
                'shift_id' => $shift?->id,
                'device_id' => $context->device->id,
                'staff_id' => $context->staff->id,
                'method' => $input->method,
                'status' => PaymentStatus::Confirmed,
                'exchange_rate_snapshot' => $order->exchange_rate_snapshot,
                'confirmed_at' => Date::now(),
            ]);

            if ($input->method === PaymentMethod::Cash) {
                $settlement = $this->settleCash($order, $due, $input);

                $payment->fill([
                    'amount_usd_cents' => $settlement->appliedUsdCents,
                    'amount_khr' => $settlement->keptKhr,
                    'tendered_usd_cents' => $input->tenderedUsdCents,
                    'tendered_khr' => $input->tenderedKhr,
                    'change_usd_cents' => $settlement->changeUsdCents,
                    'change_khr' => $settlement->changeKhr,
                    'rounding_khr' => $settlement->roundingKhr,
                ]);
            } else {
                $amount = (int) $input->amountUsdCents;

                if ($amount === 0 && $due > 0) {
                    throw new ApiException(ErrorCode::InsufficientTender);
                }

                if ($amount > $due) {
                    throw new ApiException(ErrorCode::AmountExceedsDue);
                }

                $payment->amount_usd_cents = $amount;
            }

            $payment->save();

            PaymentEvent::query()->create([
                'payment_id' => $payment->id,
                'type' => 'confirmed',
                'payload' => array_filter([
                    'source' => 'pos',
                    'staff_id' => $context->staff->id,
                    'reference' => $input->reference,
                ], fn (mixed $v): bool => $v !== null),
            ]);

            $order->paid_usd_cents += $payment->amount_usd_cents;

            if ($order->paid_usd_cents >= $order->total_usd_cents) {
                $order->status = OrderStatus::Paid;
                $order->paid_at = Date::now();
                $order->shift_id ??= $shift?->id;
            }

            $order->save();

            if ($order->status === OrderStatus::Paid) {
                $this->stock->handle($order);
            }
            $payment->setRelation('order', $order);

            event(PaymentConfirmed::for($payment, $order));
            event(OrderUpdated::for($order));

            return new SavedPayment($payment, true);
        });
    }

    private function settleCash(Order $order, int $due, PaymentInput $input): CashSettlement
    {
        if ($due > 0 && $input->tenderedUsdCents === 0 && $input->tenderedKhr === 0) {
            throw new ApiException(ErrorCode::InsufficientTender);
        }

        try {
            return CashTender::settle(
                $due,
                $input->tenderedUsdCents,
                $input->tenderedKhr,
                $order->rate(),
                $order->khrRounding(),
                $input->changeUsdCents,
            );
        } catch (InvalidArgumentException $e) {
            throw new ApiException(ErrorCode::ValidationFailed, errors: ['change_usd_cents' => [$e->getMessage()]]);
        }
    }
}
