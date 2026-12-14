<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Actions\TaxDocuments\IssueTaxDocument;
use App\Data\Pos\RefundInput;
use App\Enums\Currency;
use App\Enums\ErrorCode;
use App\Enums\OrderStatus;
use App\Enums\PaymentMethod;
use App\Events\OrderUpdated;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Models\Refund;
use App\Services\Audit\AuditLogger;
use App\Services\Money\Money;
use App\Services\Pos\ClientIds;
use App\Services\Pos\ManagerApproval;
use App\Services\Pos\PosContext;
use Illuminate\Support\Facades\DB;

/**
 * Gives money back on a paid order (full or partial). Needs a manager and is
 * always audited. Cash refunds come out of the device's open shift drawer, in
 * dollars or in riel at the order's rate. Idempotent by the refund id.
 */
final readonly class RefundOrder
{
    public function __construct(
        private ManagerApproval $approvals,
        private AuditLogger $audit,
        private IssueTaxDocument $taxDocuments,
    ) {}

    public function handle(PosContext $context, Order $order, RefundInput $input): Refund
    {
        $existing = Refund::query()->find($input->id);

        if ($existing !== null) {
            return $existing->order_id === $order->id ? $existing : throw new ApiException(ErrorCode::IdConflict);
        }

        ClientIds::assertFree(Refund::class, $input->id);
        $this->assertRefundable($order, $input->amountUsdCents);

        if ($input->method === PaymentMethod::Cash) {
            $context->requireOpenShift();
        }

        $approver = $this->approvals->resolve($context, $input->approval);

        return DB::transaction(function () use ($context, $order, $input, $approver): Refund {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);
            $this->assertRefundable($order, $input->amountUsdCents);

            $cash = $input->method === PaymentMethod::Cash;
            $inRiel = $cash && $input->currency === Currency::Khr;

            $refund = Refund::query()->create([
                'id' => $input->id,
                'order_id' => $order->id,
                'shift_id' => $cash ? $context->requireOpenShift()->id : $context->openShift()?->id,
                'staff_id' => $context->staff->id,
                'approved_by' => $approver->id,
                'method' => $input->method,
                'amount_usd_cents' => $input->amountUsdCents,
                'amount_khr' => $inRiel ? $order->khrRounding()->apply(Money::usdCentsToKhr($input->amountUsdCents, $order->rate())) : 0,
                'reason' => $input->reason,
            ]);

            $order->refunded_usd_cents += $input->amountUsdCents;

            if ($order->refunded_usd_cents >= $order->paid_usd_cents) {
                $order->status = OrderStatus::Refunded;
            }

            $order->version++;
            $order->save();

            // A credit note when the sale had a receipt / tax invoice.
            $this->taxDocuments->creditNoteFor($refund, $order, $context->staff);

            event(OrderUpdated::for($order));

            $this->audit->log('order.refunded', $order, $context->staff, [
                'refund_id' => $refund->id,
                'amount_usd_cents' => $refund->amount_usd_cents,
                'amount_khr' => $refund->amount_khr,
                'method' => $refund->method->value,
                'reason' => $refund->reason,
            ], $context->branch->id, $approver);

            return $refund;
        });
    }

    private function assertRefundable(Order $order, int $amount): void
    {
        if ($order->paid_usd_cents === 0 || ! in_array($order->status, [OrderStatus::Paid, OrderStatus::Refunded], true)) {
            throw new ApiException(ErrorCode::OrderNotPaid);
        }

        if ($amount > $order->refundableUsdCents()) {
            throw new ApiException(ErrorCode::RefundExceedsPaid);
        }
    }
}
