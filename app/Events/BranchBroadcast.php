<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Order;
use App\Models\Payment;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Base for real-time events to the devices of one branch, on the private
 * channel `tenant.{tenant}.branch.{branch}`. Sent after the transaction
 * commits; the payload is plain data (no models), so queued broadcasts never
 * touch tenant data again. Devices fetch the full order when they need it.
 */
abstract class BranchBroadcast implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable;
    use InteractsWithSockets;

    /**
     * @param  array<string, mixed>  $payload
     */
    public function __construct(
        public readonly int $tenantId,
        public readonly int $branchId,
        public readonly array $payload,
    ) {}

    public static function channelName(int $tenantId, int $branchId): string
    {
        return "tenant.{$tenantId}.branch.{$branchId}";
    }

    /** @return list<PrivateChannel> */
    public function broadcastOn(): array
    {
        return [new PrivateChannel(self::channelName($this->tenantId, $this->branchId))];
    }

    /** @return array<string, mixed> */
    public function broadcastWith(): array
    {
        return $this->payload;
    }

    /** @return array<string, mixed> */
    protected static function orderSummary(Order $order): array
    {
        return [
            'id' => $order->id,
            'number' => $order->number,
            'display_number' => $order->displayNumber(),
            'status' => $order->status->value,
            'source' => $order->source->value,
            'table_id' => $order->table_id,
            'version' => $order->version,
            'device_id' => $order->device_id,
            'total_usd_cents' => $order->total_usd_cents,
            'total_khr' => $order->total_khr,
            'paid_usd_cents' => $order->paid_usd_cents,
            'due_usd_cents' => $order->dueUsdCents(),
            'updated_at' => $order->updated_at?->toIso8601ZuluString(),
        ];
    }

    /** @return array<string, mixed> */
    protected static function paymentSummary(Payment $payment): array
    {
        return [
            'id' => $payment->id,
            'order_id' => $payment->order_id,
            'method' => $payment->method->value,
            'status' => $payment->status->value,
            'amount_usd_cents' => $payment->amount_usd_cents,
            'amount_khr' => $payment->amount_khr,
            'currency' => $payment->currency,
            'confirmed_at' => $payment->confirmed_at?->toIso8601ZuluString(),
        ];
    }
}
