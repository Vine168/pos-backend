<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Kitchen\UpdateKitchenStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\UpdateKitchenStatusRequest;
use App\Http\Resources\Api\V1\KitchenTicketResource;
use App\Models\Device;
use App\Models\OrderItem;
use App\Services\Kitchen\KitchenTickets;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/** Kitchen screen: device token only (kitchen tablets need no staff PIN). */
final class KitchenController extends Controller
{
    /**
     * Kitchen tickets.
     *
     * Orders of this branch with lines sent and not yet served, oldest first.
     * Refetch on `order.created`, `order.updated` and `kitchen.updated`.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var Device $device */
        $device = $request->user();

        return KitchenTicketResource::collection(KitchenTickets::forBranch($device->branch_id));
    }

    /**
     * Move lines along the kitchen.
     *
     * `status`: sent, preparing, ready or served. Broadcasts `kitchen.updated`.
     */
    public function updateStatus(UpdateKitchenStatusRequest $request, UpdateKitchenStatus $action): JsonResponse
    {
        /** @var Device $device */
        $device = $request->user();

        $items = $action->handle($device, $request->itemIds(), $request->status());

        return response()->json([
            'data' => $items->map(fn (OrderItem $item): array => KitchenTicketResource::item($item))->values()->all(),
        ]);
    }
}
