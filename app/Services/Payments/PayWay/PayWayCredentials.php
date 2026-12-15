<?php

declare(strict_types=1);

namespace App\Services\Payments\PayWay;

use App\Models\Tenant;

/**
 * An ABA PayWay merchant account: the shop's own (Settings › Payments) or,
 * outside production and only when PAYWAY_USE_PLATFORM_ACCOUNT=true, the
 * platform's sandbox account from .env for testing.
 */
final readonly class PayWayCredentials
{
    public function __construct(public string $merchantId, public string $apiKey) {}

    public static function forTenant(?Tenant $tenant): ?self
    {
        $own = $tenant?->payway_credentials;

        if (is_array($own) && ($own['merchant_id'] ?? '') !== '' && ($own['api_key'] ?? '') !== '') {
            return new self((string) $own['merchant_id'], (string) $own['api_key']);
        }

        return self::platform();
    }

    /** The .env sandbox account, never in production. */
    public static function platform(): ?self
    {
        if (app()->isProduction() || ! config('payments.gateways.payway.use_platform_account')) {
            return null;
        }

        $merchantId = (string) config('payments.gateways.payway.merchant_id');
        $apiKey = (string) config('payments.gateways.payway.api_key');

        return $merchantId !== '' && $apiKey !== '' ? new self($merchantId, $apiKey) : null;
    }
}
