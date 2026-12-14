<?php

declare(strict_types=1);

namespace App\Events;

use App\Models\Order;
use App\Models\Payment;

/**
 * A payment was confirmed by the server (cash at the counter, or a provider
 * confirming a KHQR). The POS showing the QR code moves on when it gets this.
 */
final class PaymentConfirmed extends BranchBroadcast
{
    public static function for(Payment $payment, Order $order): self
    {
        return new self($order->tenant_id, $order->branch_id, [
            'payment' => self::paymentSummary($payment),
            'order' => self::orderSummary($order),
        ]);
    }

    public function broadcastAs(): string
    {
        return 'payment.confirmed';
    }
}
