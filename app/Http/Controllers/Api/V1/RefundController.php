<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Orders\RefundOrder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\RefundOrderRequest;
use App\Http\Resources\Api\V1\OrderResource;
use App\Http\Resources\Api\V1\RefundResource;
use App\Models\Order;
use App\Services\Pos\PosContext;
use Illuminate\Http\JsonResponse;

final class RefundController extends Controller
{
    /**
     * Refund an order.
     *
     * Full or partial. Needs a manager (signed in, or `approval` with a manager's PIN).
     * Cash refunds come out of this device's open shift. Idempotent by `id`.
     */
    public function store(RefundOrderRequest $request, Order $order, RefundOrder $refund): JsonResponse
    {
        $context = PosContext::fromRequest($request);
        $context->assertBranch($order->branch_id);

        $result = $refund->handle($context, $order, $request->toInput());

        return response()->json([
            'data' => new RefundResource($result),
            'order' => new OrderResource($order->refresh()->load(['items.modifiers', 'payments', 'refunds'])),
        ], $result->wasRecentlyCreated ? 201 : 200);
    }
}
