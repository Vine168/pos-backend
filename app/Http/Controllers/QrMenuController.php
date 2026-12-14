<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Livewire\QrMenu;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/** Public QR menu page; the Livewire component checks the code and sets the tenant. */
final class QrMenuController extends Controller
{
    public function __invoke(Request $request, string $code): View
    {
        $lang = $request->query('lang');

        return view('qr-menu.page', [
            'code' => $code,
            'lang' => is_string($lang) && in_array($lang, QrMenu::LOCALES, true) ? $lang : null,
        ]);
    }
}
