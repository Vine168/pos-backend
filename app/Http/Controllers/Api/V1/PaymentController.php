<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Payments\ApplyGatewayResult;
use App\Actions\Payments\CreateKhqrPayment;
use App\Actions\Payments\RecordPayment;
use App\Enums\ErrorCode;
use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RecordPaymentRequest;
use App\Http\Resources\Api\V1\OrderResource;
use App\Http\Resources\Api\V1\PaymentResource;
use App\Models\Order;
use App\Models\Payment;
use App\Services\Payments\GatewayException;
use App\Services\Payments\PaymentGateways;
use App\Services\Pos\PosContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class PaymentController extends Controller
{
    /**
     * Pay an order (cash, card, other).
     *
     * Cash needs an open shift on this device. Send what the customer handed
     * over (`tendered_usd_cents`, `tendered_khr`); the server works out the
     * change (in riel, unless `change_usd_cents` says how much to give in dollars).
     * Less than the amount due records a partial payment.
     *
     * KHQR (`method: "khqr"`, `currency: "usd" | "khr"`) charges what is left to
     * pay: the payment starts `pending` with a `qr_payload` to show, and becomes
     * `confirmed` only when the provider confirms it (listen for `payment.confirmed`
     * or poll `GET /payments/{id}`). Idempotent by `id`.
     */
    public function store(RecordPaymentRequest $request, Order $order, RecordPayment $record, CreateKhqrPayment $khqr): JsonResponse
    {
        $context = PosContext::fromRequest($request);
        $context->assertBranch($order->branch_id);

        $input = $request->toInput();
        $saved = $input->method === PaymentMethod::Khqr
            ? $khqr->handle($context, $order, $input)
            : $record->handle($context, $order, $input);
        $payment = $saved->payment->load('order');

        return response()->json([
            'data' => new PaymentResource($payment),
            'order' => new OrderResource($payment->order->load(['items.modifiers', 'payments'])),
        ], $saved->created ? 201 : 200);
    }

    /**
     * Check a KHQR payment now.
     *
     * Asks the provider for the payment's status right away (e.g. when the customer
     * shows that they paid) and returns the payment.
     */
    public function check(Request $request, Payment $payment, PaymentGateways $gateways, ApplyGatewayResult $apply): PaymentResource
    {
        $payment->load('order');
        PosContext::fromRequest($request)->assertBranch($payment->order->branch_id);

        $gateway = $payment->provider !== null ? $gateways->get($payment->provider) : null;

        if ($payment->status === PaymentStatus::Pending && $gateway !== null) {
            try {
                $result = $gateway->checkStatus($payment);
            } catch (GatewayException $e) {
                throw new ApiException(ErrorCode::PaymentGatewayError, previous: $e);
            }

            $payment = $apply->handle($payment->id, $result, 'status_check')->load('order');
        }

        return new PaymentResource($payment);
    }

    /**
     * Show a payment (e.g. to poll a KHQR payment's status).
     */
    public function show(Request $request, Payment $payment): PaymentResource
    {
        $payment->load('order');
        PosContext::fromRequest($request)->assertBranch($payment->order->branch_id);

        return new PaymentResource($payment);
    }
}
