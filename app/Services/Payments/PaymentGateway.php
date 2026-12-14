<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Models\Payment;
use Illuminate\Http\Request;

/**
 * A payment provider that charges a customer outside the POS (KHQR, cards...).
 * The server — never the POS — learns the outcome, from the provider's webhook
 * or by asking it (checkStatus), and only then confirms the payment.
 */
interface PaymentGateway
{
    /** Stable provider key, stored on payments.provider and used in the webhook URL. */
    public function name(): string;

    /**
     * Creates a QR charge for the amount.
     *
     * @throws GatewayException when the provider cannot be reached or refuses
     */
    public function createKhqr(KhqrRequest $request): KhqrCharge;

    /**
     * Asks the provider for the current status of a payment it created.
     *
     * @throws GatewayException
     */
    public function checkStatus(Payment $payment): GatewayResult;

    /**
     * Verifies a webhook call (signature first) and reads it.
     *
     * @throws InvalidWebhookSignature when the call is not provably from the provider
     */
    public function handleWebhook(Request $request): GatewayResult;
}
