<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\TaxDocument;
use App\Models\User;
use App\Services\Tenancy\TenantContext;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** A printable receipt / tax invoice / credit note for the shop's office users. */
final class PrintTaxDocumentController extends Controller
{
    public function __invoke(Request $request, int $taxDocument, TenantContext $tenancy): View
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->isTenantUser() && $user->tenant_id !== null && $user->active, 403);

        $tenancy->set($user->tenant_id);
        app()->setLocale($user->locale ?? $user->tenant->locale ?? 'km');

        $document = TaxDocument::query()->with(['original', 'order'])->findOrFail($taxDocument);

        return view('tax-documents.print', ['doc' => $document]);
    }
}
