<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\Bootstrap\BuildBootstrap;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\BootstrapRequest;
use App\Http\Resources\Api\V1\BootstrapResource;
use App\Models\Device;

final class BootstrapController extends Controller
{
    /**
     * Offline bootstrap.
     *
     * Everything the POS needs to sell offline: tenant settings, branch, exchange
     * rate, catalog and staff list (no PIN hashes). Pass `updated_since` (the
     * previous `server_time`) to receive only changes and deleted ids.
     */
    public function __invoke(BootstrapRequest $request, BuildBootstrap $build): BootstrapResource
    {
        /** @var Device $device */
        $device = $request->user();

        return new BootstrapResource($build->handle($device, $request->since()));
    }
}
