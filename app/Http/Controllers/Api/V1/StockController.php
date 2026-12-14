<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\ErrorCode;
use App\Enums\Module;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\StockLevelResource;
use App\Models\Device;
use App\Models\StockLevel;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class StockController extends Controller
{
    /**
     * Stock at this branch.
     *
     * Retail module. Stock goes down when an order is paid; receiving and counts are done in the office.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        /** @var Device $device */
        $device = $request->user();

        if (! $device->tenant?->hasModule(Module::Retail)) {
            throw new ApiException(ErrorCode::ModuleNotEnabled);
        }

        return StockLevelResource::collection(
            StockLevel::query()->where('branch_id', $device->branch_id)->orderBy('product_id')->orderByRaw('variant_id asc nulls first')->get(),
        );
    }
}
