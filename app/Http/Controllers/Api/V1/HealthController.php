<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Date;

final class HealthController extends Controller
{
    /**
     * API health check.
     *
     * Lets the POS check connectivity and its clock against the server's (UTC).
     *
     * @unauthenticated
     */
    public function __invoke(): JsonResponse
    {
        return response()->json([
            'status' => 'ok',
            'api_version' => 'v1',
            'server_time' => Date::now('UTC')->toIso8601ZuluString(),
        ]);
    }
}
