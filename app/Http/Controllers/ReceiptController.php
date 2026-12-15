<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Livewire\QrMenu;
use App\Models\Order;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;

/**
 * E-receipt (QR-Journey-3 "Get e-receipt"): the receipt of one paid order on
 * a public page. The link is signed, so only someone given it can open it.
 */
final class ReceiptController extends Controller
{
    public static function url(Order $order, ?string $lang = null): string
    {
        return URL::signedRoute('receipt', array_filter(['order' => $order->id, 'lang' => $lang]));
    }

    public function __invoke(Request $request, TenantContext $tenancy, string $order): Response
    {
        $lang = $request->query('lang');
        app()->setLocale(is_string($lang) && in_array($lang, QrMenu::LOCALES, true) ? $lang : 'km');

        $found = $tenancy->withoutTenancy(fn (): ?Order => Order::query()->with('branch.tenant')->find($order));
        abort_if($found === null, 404);

        return $tenancy->run($found->tenant_id, function () use ($found): Response {
            $found->load(['items.modifiers', 'payments', 'refunds', 'diningTable']);
            $tenant = $found->branch->tenant;
            $paid = in_array($found->status, [OrderStatus::Paid, OrderStatus::Refunded], true);

            return response()->view('receipts.show', [
                'order' => $found,
                'tenant' => $tenant,
                'branch' => $found->branch,
                'paid' => $paid,
                'payments' => $found->payments->where('status', PaymentStatus::Confirmed)->values(),
                'logo' => $tenant->logo_path !== null ? Storage::disk('public')->url($tenant->logo_path) : null,
                'tz' => $found->branch->effectiveTimezone(),
                'locale' => app()->getLocale(),
            ], $paid ? 200 : 404)->header('X-Robots-Tag', 'noindex');
        });
    }
}
