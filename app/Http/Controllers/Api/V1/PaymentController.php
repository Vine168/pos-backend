<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Payments\RecordPayment;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RecordPaymentRequest;
use App\Http\Resources\Api\V1\OrderResource;
use App\Http\Resources\Api\V1\PaymentResource;
use App\Models\Order;
use App\Models\Payment;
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
     * Less than the amount due records a partial payment. Idempotent by `id`.
     */
    public function store(RecordPaymentRequest $request, Order $order, RecordPayment $record): JsonResponse
    {
        $context = PosContext::fromRequest($request);
        $context->assertBranch($order->branch_id);

        $saved = $record->handle($context, $order, $request->toInput());
        $payment = $saved->payment->load('order');

        return response()->json([
            'data' => new PaymentResource($payment),
            'order' => new OrderResource($payment->order->load(['items.modifiers', 'payments'])),
        ], $saved->created ? 201 : 200);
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
