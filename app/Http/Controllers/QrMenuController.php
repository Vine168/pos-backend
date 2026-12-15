<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Livewire\QrMenu;
use App\Models\QrCode;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Public QR menu page; the Livewire component checks the code again and sets
 * the tenant. A code that is unknown, switched off or replaced gets
 * QR-Edge-2 "This QR code no longer works" (404).
 */
final class QrMenuController extends Controller
{
    public function __invoke(Request $request, TenantContext $tenancy, string $code): Response
    {
        $lang = $request->query('lang');
        $qr = $tenancy->withoutTenancy(fn (): ?QrCode => QrCode::query()->with('branch.tenant')->where('code', $code)->first());

        if (! QrMenu::usable($qr)) {
            $locale = in_array($lang, QrMenu::LOCALES, true) ? $lang : 'km';
            app()->setLocale($locale);

            return response()->view('qr-menu.invalid', ['code' => $code, 'shopOff' => $qr !== null && $qr->active], 404);
        }

        return response()->view('qr-menu.page', [
            'code' => $code,
            'lang' => is_string($lang) && in_array($lang, QrMenu::LOCALES, true) ? $lang : null,
        ]);
    }
}
