<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Sync\RunSyncBatch;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\SyncRequest;
use App\Services\Pos\PosContext;
use Illuminate\Http\JsonResponse;

final class SyncController extends Controller
{
    /**
     * Offline sync.
     *
     * Replays operations queued while offline (orders, payments, voids, refunds,
     * shifts, cash movements) in order. Always 200: check each result's `status`
     * and `code`. Safe to resend — every operation is idempotent by its id.
     */
    public function __invoke(SyncRequest $request, RunSyncBatch $run): JsonResponse
    {
        return response()->json([
            'results' => $run->handle(PosContext::fromRequest($request), $request->operations(), $request),
            'server_time' => now()->utc()->toIso8601ZuluString(),
        ]);
    }
}
