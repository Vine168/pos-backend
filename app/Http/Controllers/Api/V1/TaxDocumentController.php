<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Actions\TaxDocuments\IssueTaxDocument;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\IssueTaxDocumentRequest;
use App\Http\Resources\Api\V1\TaxDocumentResource;
use App\Models\Order;
use App\Models\TaxDocument;
use App\Services\Pos\PosContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

final class TaxDocumentController extends Controller
{
    /**
     * Issue a receipt or tax invoice.
     *
     * For a paid order. With `buyer.vat_tin` it is a tax invoice (the shop needs its VAT TIN),
     * otherwise a receipt. Once per order: asking again returns the same document.
     */
    public function store(IssueTaxDocumentRequest $request, Order $order, IssueTaxDocument $issue): JsonResponse
    {
        $context = PosContext::fromRequest($request);
        $context->assertBranch($order->branch_id);

        $before = TaxDocument::query()->where('order_id', $order->id)->exists();
        $document = $issue->forOrder($order, $request->buyer(), $context->staff);

        return (new TaxDocumentResource($document))->response()->setStatusCode($before ? 200 : 201);
    }

    /** Tax documents of an order (its receipt or tax invoice, and credit notes). */
    public function index(Request $request, Order $order): AnonymousResourceCollection
    {
        PosContext::fromRequest($request)->assertBranch($order->branch_id);

        return TaxDocumentResource::collection(TaxDocument::query()->where('order_id', $order->id)->orderBy('id')->get());
    }
}
