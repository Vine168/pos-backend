<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\Data\Pos\ApprovalInput;
use App\Enums\ErrorCode;
use App\Enums\KitchenStatus;
use App\Enums\OrderStatus;
use App\Events\OrderUpdated;
use App\Exceptions\ApiException;
use App\Models\Order;
use App\Services\Audit\AuditLogger;
use App\Services\Pos\ManagerApproval;
use App\Services\Pos\PosContext;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Cancels an unpaid order. Needs a manager; always audited. An order with
 * payments must be refunded instead. Voiding twice is a no-op.
 */
final readonly class VoidOrder
{
    public function __construct(
        private ManagerApproval $approvals,
        private AuditLogger $audit,
    ) {}

    public function handle(PosContext $context, Order $order, string $reason, ?ApprovalInput $approval): Order
    {
        if ($order->status === OrderStatus::Voided) {
            return $order;
        }

        $this->assertVoidable($order);
        $approver = $this->approvals->resolve($context, $approval);

        return DB::transaction(function () use ($context, $order, $reason, $approver): Order {
            $order = Order::query()->lockForUpdate()->findOrFail($order->id);

            if ($order->status === OrderStatus::Voided) {
                return $order;
            }

            $this->assertVoidable($order);

            $order->forceFill([
                'status' => OrderStatus::Voided,
                'voided_at' => Date::now(),
                'voided_by' => $approver->id,
                'void_reason' => $reason,
                'version' => $order->version + 1,
            ])->save();

            $order->items()->update(['kitchen_status' => KitchenStatus::Cancelled]);

            event(OrderUpdated::for($order));

            $this->audit->log('order.voided', $order, $context->staff, [
                'reason' => $reason,
                'total_usd_cents' => $order->total_usd_cents,
                'number' => $order->number,
            ], $context->branch->id, $approver);

            return $order;
        });
    }

    private function assertVoidable(Order $order): void
    {
        if ($order->paid_usd_cents > 0) {
            throw new ApiException(ErrorCode::OrderHasPayments);
        }

        if (! in_array($order->status, [OrderStatus::Open, OrderStatus::Sent], true)) {
            throw new ApiException(ErrorCode::OrderNotEditable);
        }
    }
}
