<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Enums\BusinessType;
use App\Enums\Module;
use App\Models\Tenant;
use App\Services\Onboarding\SetupWizard;

/** Wizard step 1: the business type switches on its modules (within the plan). */
final class ChooseBusinessType
{
    public function handle(Tenant $tenant, BusinessType $type): void
    {
        $keepQr = in_array(Module::QrMenu->value, $tenant->modules, true);

        $tenant->update([
            'business_type' => $type,
            'modules' => SetupWizard::modulesFor($tenant, $type, $keepQr),
        ]);

        SetupWizard::complete($tenant, 'type');
    }
}
