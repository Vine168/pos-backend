<?php

declare(strict_types=1);

namespace App\Actions\Payments;

use App\Actions\Onboarding\SaveKhqrSettings;
use App\Enums\KhqrMethod;
use App\Models\Tenant;
use App\Services\Audit\AuditLogger;
use App\Services\Payments\Gateways\PayWayGateway;
use App\Services\Payments\PayWay\PayWayCredentials;

/**
 * Settings › Payments: connects the shop's own ABA PayWay merchant account.
 * PayWay is asked first (a $0.01 QR, closed at once); only accepted details
 * are stored, encrypted. The KHQR settings switch to "Payment gateway".
 */
final readonly class ConnectPayWay
{
    public function __construct(private AuditLogger $audit, private SaveKhqrSettings $khqr) {}

    /**
     * @param  string  $apiKey  empty keeps the stored key (changing only the merchant id)
     * @return string|null null when connected, else PayWay's reason
     */
    public function handle(Tenant $tenant, string $merchantId, string $apiKey): ?string
    {
        $merchantId = trim($merchantId);
        $apiKey = trim($apiKey) !== '' ? trim($apiKey) : (string) ($tenant->payway_credentials['api_key'] ?? '');

        if ($merchantId === '' || $apiKey === '') {
            return __('settings.khqr.api_key_required');
        }

        $error = PayWayGateway::testConnection(new PayWayCredentials($merchantId, $apiKey));

        if ($error !== null) {
            $this->audit->log('payway.connect_failed', $tenant, auth()->user(), ['message' => $error]);

            return $error;
        }

        $tenant->update(['payway_credentials' => ['merchant_id' => $merchantId, 'api_key' => $apiKey]]);
        $this->audit->log('payway.connected', $tenant, auth()->user(), ['merchant_id' => $merchantId]);

        $khqr = $tenant->khqr ?? [];
        $this->khqr->handle(
            $tenant,
            KhqrMethod::Gateway,
            $merchantId,
            (string) ($khqr['merchant_name'] ?? mb_substr($tenant->name, 0, 25)),
            $khqr['currencies'] ?? ['usd'],
            (int) ($khqr['expiry_minutes'] ?? 5),
        );

        return null;
    }

    public function disconnect(Tenant $tenant): void
    {
        $tenant->update(['payway_credentials' => null]);
        $this->audit->log('payway.disconnected', $tenant, auth()->user());
    }
}
