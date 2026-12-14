<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Enums\KhqrMethod;
use App\Models\Tenant;
use App\Services\Audit\AuditLogger;
use App\Services\Onboarding\SetupWizard;

/**
 * Wizard step 4 (and Settings › Payments): where the shop receives KHQR money.
 * Only stored here: taking real KHQR payments needs the provider integration.
 */
final readonly class SaveKhqrSettings
{
    public const array EXPIRY_MINUTES = [3, 5, 10, 15];

    public function __construct(private AuditLogger $audit) {}

    /** @param  list<string>  $currencies  usd and/or khr */
    public function handle(Tenant $tenant, KhqrMethod $method, string $accountId, string $merchantName, array $currencies, int $expiryMinutes): void
    {
        $khqr = [
            'method' => $method->value,
            'account_id' => trim($accountId),
            'merchant_name' => trim($merchantName),
            'currencies' => array_values(array_intersect(['usd', 'khr'], $currencies)),
            'expiry_minutes' => $expiryMinutes,
        ];

        $tenant->update(['khqr' => $khqr]);
        $this->audit->log('khqr.settings_changed', $tenant, auth()->user(), ['method' => $khqr['method'], 'currencies' => $khqr['currencies']]);

        SetupWizard::complete($tenant, 'khqr');
    }
}
