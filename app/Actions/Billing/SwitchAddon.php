<?php

declare(strict_types=1);

namespace App\Actions\Billing;

use App\Enums\Module;
use App\Enums\SubscriptionStatus;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\ModuleAddons;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * BO-Billing "Add-ons": the owner adds a module its plan doesn't include, or
 * removes one. On: the module works at once and is on the next invoice (no
 * part-month charge). Off: it stops at once and isn't billed again (no refund).
 */
final readonly class SwitchAddon
{
    public function __construct(private ModuleAddons $addons, private TenantContext $tenancy, private AuditLogger $audit) {}

    public function handle(Tenant $tenant, Module $module, bool $on, User $by): Tenant
    {
        return $this->tenancy->run($tenant->id, fn (): Tenant => DB::transaction(function () use ($tenant, $module, $on, $by): Tenant {
            $tenant = Tenant::query()->with('subscription.plan')->lockForUpdate()->findOrFail($tenant->id);
            $subscription = $tenant->subscription;
            $plan = $subscription?->plan;

            if ($plan === null || $subscription->status === SubscriptionStatus::Cancelled) {
                throw new InvalidArgumentException('Add-ons need a running subscription.');
            }
            if (in_array($module->value, $plan->moduleValues(), true)) {
                throw new InvalidArgumentException('The plan already includes this module.');
            }

            $current = $this->addons->of($tenant, $plan);
            $price = $this->addons->prices()->get($module->value);

            if ($on) {
                if ($this->addons->offer($module) === null) {
                    throw new InvalidArgumentException('This module is not sold as an add-on.');
                }
                $addons = array_values(array_unique([...$current, $module->value]));
            } else {
                $addons = array_values(array_diff($current, [$module->value]));
            }

            if ($addons === $current) {
                return $tenant;
            }

            $modules = $on
                ? array_values(array_unique([...$tenant->modules, $module->value]))
                : array_values(array_diff($tenant->modules, [$module->value]));
            $tenant->update(['addon_modules' => $addons, 'modules' => $modules]);

            $this->audit->log($on ? 'module.addon_on' : 'module.addon_off', $tenant, $by, [
                'module' => $module->value,
                'price_usd_cents' => $price?->price_usd_cents,
            ]);

            return $tenant;
        }));
    }
}
