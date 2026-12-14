<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Enums\Currency;
use App\Models\ExchangeRate;
use App\Models\Tenant;
use App\Services\Audit\AuditLogger;
use App\Services\Onboarding\SetupWizard;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/** Wizard step 3: menu currency, exchange rate, riel rounding and change in riel first. */
final readonly class SaveCurrencySettings
{
    public const array ROUNDING_UNITS = [100, 500, 1000];

    public function __construct(private TenantContext $tenancy, private AuditLogger $audit) {}

    public function handle(Tenant $tenant, Currency $currency, int $usdToKhr, int $roundingUnit, bool $changeKhrFirst): void
    {
        DB::transaction(function () use ($tenant, $currency, $usdToKhr, $roundingUnit, $changeKhrFirst): void {
            $tenant->update([
                'default_currency' => $currency,
                'khr_rounding_unit' => $roundingUnit,
                'change_khr_first' => $changeKhrFirst,
            ]);

            $this->tenancy->run($tenant->id, function () use ($usdToKhr): void {
                $current = ExchangeRate::query()->latest('effective_from')->latest('id')->first();
                if ($current?->usd_to_khr !== $usdToKhr) {
                    $rate = ExchangeRate::query()->create(['usd_to_khr' => $usdToKhr, 'effective_from' => Date::now()]);
                    $this->audit->log('exchange_rate.changed', $rate, auth()->user(), ['from' => $current?->usd_to_khr, 'to' => $usdToKhr]);
                }
            });

            SetupWizard::complete($tenant, 'currency');
        });
    }
}
