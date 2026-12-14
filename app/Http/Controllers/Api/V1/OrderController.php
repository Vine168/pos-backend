<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Orders\MoveOrderItems;
use App\Actions\Orders\SaveOrder;
use App\Actions\Orders\VoidOrder;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ListOrdersRequest;
use App\Http\Requests\Api\V1\MoveOrderItemsRequest;
use App\Http\Requests\Api\V1\SaveOrderRequest;
use App\Http\Requests\Api\V1\VoidOrderRequest;
use App\Http\Resources\Api\V1\OrderResource;
use App\Models\Order;
use App\Services\Pos\PosContext;
use App\Services\Time\BusinessDay;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Date;

final class OrderController extends Controller
{
    /**
     * Recent orders.
     *
     * Orders of this device's branch for one business day (default: today), newest first.
     */
    public function index(ListOrdersRequest $request): AnonymousResourceCollection
    {
        $context = PosContext::fromRequest($request);
        $date = $request->validated('business_date')
            ?? BusinessDay::for(Date::now(), $context->branch->effectiveTimezone(), (string) $context->branch->business_day_cutoff)->toDateString();

        $orders = Order::query()
            ->with(['items.modifiers', 'payments', 'refunds'])
            ->where('branch_id', $context->branch->id)
            ->whereDate('business_date', $date)
            ->when($request->validated('status'), fn ($q, $status) => $q->where('status', $status))
            ->when($request->validated('source'), fn ($q, $source) => $q->where('source', $source))
            ->orderByDesc('number')
            ->paginate($request->integer('per_page', 50));

        return OrderResource::collection($orders);
    }

    /**
     * Create or update an order.
     *
     * Idempotent by `id` (a UUID made by the POS): returns 201 when created, 200
     * when an existing order was updated (or is already closed and was left unchanged).
     * The server prices every line and computes all totals.
     */
    public function store(SaveOrderRequest $request, SaveOrder $save): JsonResponse
    {
        $saved = $save->handle(PosContext::fromRequest($request), $request->toInput());

        return (new OrderResource($saved->order))->response()->setStatusCode($saved->created ? 201 : 200);
    }

    /**
     * Show an order.
     */
    public function show(Request $request, Order $order): OrderResource
    {
        PosContext::fromRequest($request)->assertBranch($order->branch_id);

        return new OrderResource($order->load(['items.modifiers', 'payments', 'refunds']));
    }

    /**
     * Void an order.
     *
     * Cancels an unpaid order. Needs a manager: either signed in, or `approval` with a manager's PIN.
     */
    public function void(VoidOrderRequest $request, Order $order, VoidOrder $void): OrderResource
    {
        $context = PosContext::fromRequest($request);
        $context->assertBranch($order->branch_id);

        $order = $void->handle($context, $order, (string) $request->validated('reason'), $request->approval());

        return new OrderResource($order->load(['items.modifiers', 'payments', 'refunds']));
    }

    /**
     * Move items to another order.
     *
     * Merges tables or splits a bill by item: whole lines move from this unpaid
     * order to `target_order_id` (an open order of the branch) or to a new order
     * `new_order_id` (client UUID) on this order's table or `table_id`. Lines keep
     * their prices and kitchen progress. An order left empty is closed. Orders with
     * a discount are refused (`ORDER_HAS_DISCOUNT`). Returns both orders.
     */
    public function moveItems(MoveOrderItemsRequest $request, Order $order, MoveOrderItems $move): JsonResponse
    {
        $context = PosContext::fromRequest($request);
        $context->assertBranch($order->branch_id);

        $target = $request->validated('target_order_id');
        $newId = $request->validated('new_order_id');
        $table = $request->validated('table_id');
        $version = $request->validated('version');

        [$source, $into] = $move->handle(
            $context,
            $order,
            $request->itemIds(),
            is_string($target) ? $target : null,
            is_string($newId) ? $newId : null,
            is_numeric($table) ? (int) $table : null,
            is_numeric($version) ? (int) $version : null,
        );

        $with = ['items.modifiers', 'payments', 'refunds'];

        return response()->json([
            'data' => new OrderResource($source->load($with)),
            'target' => new OrderResource($into->load($with)),
        ]);
    }
}
