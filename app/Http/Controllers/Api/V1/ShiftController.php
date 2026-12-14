<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Shifts\CloseShift;
use App\Actions\Shifts\OpenShift;
use App\Actions\Shifts\RecordCashMovement;
use App\Enums\CashMovementType;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\CashMovementRequest;
use App\Http\Requests\Api\V1\CloseShiftRequest;
use App\Http\Requests\Api\V1\DrawerOpenRequest;
use App\Http\Requests\Api\V1\OpenShiftRequest;
use App\Http\Resources\Api\V1\CashMovementResource;
use App\Http\Resources\Api\V1\ShiftResource;
use App\Models\Shift;
use App\Services\Audit\AuditLogger;
use App\Services\Pos\PosContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ShiftController extends Controller
{
    /**
     * Current shift.
     *
     * The open shift of this device, with the cash expected in the drawer right now; `data` is null when none is open.
     */
    public function current(Request $request): JsonResponse
    {
        $shift = PosContext::fromRequest($request)->openShift();

        return response()->json(['data' => $shift !== null ? new ShiftResource($shift) : null]);
    }

    /**
     * Open a shift.
     *
     * Starts this device's cash drawer session with the starting float. Idempotent by `id`.
     */
    public function open(OpenShiftRequest $request, OpenShift $open): JsonResponse
    {
        $openedAt = $request->validated('opened_at');

        $shift = $open->handle(
            PosContext::fromRequest($request),
            (string) $request->validated('id'),
            $request->integer('opening_cash_usd_cents'),
            $request->integer('opening_cash_khr'),
            is_string($openedAt) ? CarbonImmutable::parse($openedAt)->utc() : null,
        );

        return (new ShiftResource($shift))->response()->setStatusCode($shift->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Close a shift.
     *
     * Send the cash counted in each currency. A difference over $1 (both currencies together) needs `variance_note`.
     */
    public function close(CloseShiftRequest $request, Shift $shift, CloseShift $close): ShiftResource
    {
        $context = PosContext::fromRequest($request);
        $this->assertOwnShift($context, $shift);

        return new ShiftResource($close->handle(
            $context,
            $shift,
            $request->integer('counted_cash_usd_cents'),
            $request->integer('counted_cash_khr'),
            $request->validated('variance_note'),
        ));
    }

    /**
     * Cash in / out.
     *
     * Records cash put into or taken out of the drawer outside of sales. Idempotent by `id`.
     */
    public function cashMovement(CashMovementRequest $request, Shift $shift, RecordCashMovement $record): JsonResponse
    {
        $context = PosContext::fromRequest($request);
        $this->assertOwnShift($context, $shift);

        $movement = $record->handle(
            $context,
            $shift,
            (string) $request->validated('id'),
            CashMovementType::from((string) $request->validated('type')),
            $request->integer('amount_usd_cents'),
            $request->integer('amount_khr'),
            (string) $request->validated('reason'),
        );

        return (new CashMovementResource($movement))->response()->setStatusCode($movement->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Drawer opened (no sale).
     *
     * Call when the cash drawer is opened without a sale, so it is in the audit log.
     */
    public function drawerOpen(DrawerOpenRequest $request, AuditLogger $audit): Response
    {
        $context = PosContext::fromRequest($request);
        $shift = $context->openShift();

        $audit->log('cash_drawer.opened', $shift ?? $context->device, $context->staff, [
            'cause' => 'no_sale',
            'reason' => $request->validated('reason'),
            'shift_id' => $shift?->id,
        ], $context->branch->id);

        return response()->noContent();
    }

    private function assertOwnShift(PosContext $context, Shift $shift): void
    {
        if ($shift->device_id !== $context->device->id) {
            throw new ApiException(ErrorCode::NotFound);
        }
    }
}
