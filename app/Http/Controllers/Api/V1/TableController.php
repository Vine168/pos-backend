<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\ErrorCode;
use App\Enums\Module;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\DiningTableResource;
use App\Models\Device;
use App\Models\DiningTable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class TableController extends Controller
{
    /**
     * Floor view.
     *
     * Active tables of this device's branch with the orders still open on each (restaurant module).
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var Device $device */
        $device = $request->user();

        if (! $device->tenant?->hasModule(Module::Restaurant)) {
            throw new ApiException(ErrorCode::ModuleNotEnabled);
        }

        $tables = DiningTable::query()
            ->where('branch_id', $device->branch_id)
            ->where('active', true)
            ->with(['openOrders' => fn ($q) => $q->orderBy('opened_at')])
            ->orderBy('sort')->orderBy('name')
            ->get();

        return DiningTableResource::collection($tables);
    }
}
