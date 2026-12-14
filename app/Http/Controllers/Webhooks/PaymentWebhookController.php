<?php

declare(strict_types=1);

namespace App\Http\Controllers\Webhooks;

use App\Actions\Payments\ApplyGatewayResult;
use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\Payment;
use App\Services\Payments\PaymentGateways;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

final class PaymentWebhookController extends Controller
{
    /**
     * Payment provider webhook.
     *
     * Called by a payment provider. The gateway verifies the signature before
     * anything is read; the payment is found by provider reference (any tenant),
     * then updated for its own tenant. Unknown references are acknowledged and
     * logged so providers do not retry forever.
     */
    public function __invoke(Request $request, string $provider, PaymentGateways $gateways, ApplyGatewayResult $apply, TenantContext $tenancy): JsonResponse
    {
        $gateway = $gateways->get($provider) ?? throw new ApiException(ErrorCode::NotFound);
        $result = $gateway->handleWebhook($request);

        /** @var Payment|null $payment */
        $payment = $tenancy->withoutTenancy(fn () => Payment::query()
            ->where('provider', $gateway->name())
            ->where('provider_ref', $result->providerRef)
            ->first());

        if ($payment === null) {
            Log::warning('Payment webhook for an unknown reference.', ['provider' => $provider, 'ref' => $result->providerRef]);

            return response()->json(['received' => true]);
        }

        $tenancy->run($payment->tenant_id, fn () => $apply->handle($payment->id, $result, 'webhook'));

        return response()->json(['received' => true]);
    }
}
