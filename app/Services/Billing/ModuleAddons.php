<?php

declare(strict_types=1);

namespace App\Services\Billing;

use App\Enums\BillingInterval;
use App\Enums\Module;
use App\Models\ModulePrice;
use App\Models\Plan;
use App\Models\Tenant;
use Illuminate\Support\Collection;

/**
 * Module add-ons: modules a shop adds on top of its plan, each at a monthly
 * price (ModulePrice). Billed on the next invoice at the price of that day;
 * no part-month charges. Scoped to the request, so prices are read once.
 */
final class ModuleAddons
{
    /** @var Collection<string, ModulePrice>|null */
    private ?Collection $prices = null;

    /** @return Collection<string, ModulePrice> every price set, by module value */
    public function prices(): Collection
    {
        return $this->prices ??= ModulePrice::query()->get()->keyBy(fn (ModulePrice $p): string => $p->module->value);
    }

    public function flush(): void
    {
        $this->prices = null;
    }

    /** The price a shop can buy the module for now, if it's offered. */
    public function offer(Module $module): ?ModulePrice
    {
        $price = $this->prices()->get($module->value);

        return $module !== Module::Core && $price?->active ? $price : null;
    }

    /** @return list<string> the shop's add-ons (never a module its plan includes) */
    public function of(Tenant $tenant, ?Plan $plan = null): array
    {
        $plan ??= $tenant->subscription?->plan;
        $included = $plan?->moduleValues() ?? [Module::Core->value];

        return array_values(array_diff(array_intersect($tenant->addon_modules ?? [], Module::values()), $included));
    }

    /**
     * The shop's modules on a plan: the plan's, plus its add-ons.
     *
     * @param  list<string>  $addons
     * @return list<string>
     */
    public static function modulesFor(Plan $plan, array $addons): array
    {
        return array_values(array_unique([...$plan->moduleValues(), ...array_diff($addons, $plan->moduleValues())]));
    }

    /**
     * Add-on monthly price in cents. An add-on no longer offered keeps its last price.
     *
     * @param  list<string>  $addons
     */
    public function monthlyCents(array $addons): int
    {
        return (int) collect($addons)->sum(fn (string $m): int => $this->prices()->get($m)->price_usd_cents ?? 0);
    }

    /**
     * Invoice lines for a period of the plan: the plan, then each add-on (12 months on a yearly plan).
     *
     * @param  list<string>  $addons
     * @return list<array{kind: string, module: string|null, name: array<string, string>, amount_usd_cents: int}>
     */
    public function lines(Plan $plan, array $addons): array
    {
        $months = $plan->interval === BillingInterval::Year ? 12 : 1;
        $lines = [['kind' => 'plan', 'module' => null, 'name' => $plan->name, 'amount_usd_cents' => $plan->price_usd_cents]];

        foreach ($addons as $value) {
            $module = Module::from($value);
            $lines[] = [
                'kind' => 'addon',
                'module' => $value,
                'name' => ['en' => $module->label('en'), 'km' => $module->label('km')],
                'amount_usd_cents' => ($this->prices()->get($value)->price_usd_cents ?? 0) * $months,
            ];
        }

        return $lines;
    }
}
