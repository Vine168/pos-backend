<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use App\Enums\BusinessType;
use App\Enums\Module;
use App\Models\Tenant;
use Illuminate\Support\Facades\Date;

/**
 * Progress through the 7-step setup wizard, kept on the tenant
 * (`onboarding` = {done: [...], skipped: [...]}, `onboarded_at` once finished).
 */
final class SetupWizard
{
    public const array STEPS = ['type', 'shop', 'currency', 'khqr', 'products', 'printer', 'qr'];

    public const array OPTIONAL = ['printer', 'qr'];

    public static function needsSetup(Tenant $tenant): bool
    {
        return $tenant->onboarded_at === null;
    }

    public static function isDone(Tenant $tenant, string $step): bool
    {
        return in_array($step, $tenant->onboarding['done'] ?? [], true);
    }

    public static function isSkipped(Tenant $tenant, string $step): bool
    {
        return in_array($step, $tenant->onboarding['skipped'] ?? [], true);
    }

    /** The first step neither done nor skipped (the last step when all are). */
    public static function currentStep(Tenant $tenant): string
    {
        foreach (self::STEPS as $step) {
            if (! self::isDone($tenant, $step) && ! self::isSkipped($tenant, $step)) {
                return $step;
            }
        }

        return self::STEPS[count(self::STEPS) - 1];
    }

    public static function complete(Tenant $tenant, string $step): void
    {
        self::record($tenant, $step, 'done');
    }

    public static function skip(Tenant $tenant, string $step): void
    {
        self::record($tenant, $step, 'skipped');
    }

    public static function finish(Tenant $tenant): void
    {
        $tenant->forceFill(['onboarded_at' => Date::now()])->save();
    }

    /**
     * Modules a business type switches on (core always). With a plan, only what the plan includes.
     *
     * @return list<string>
     */
    public static function modulesFor(Tenant $tenant, BusinessType $type, bool $qrMenu = false): array
    {
        $wanted = match ($type) {
            BusinessType::Cafe, BusinessType::BubbleTea => [Module::Cafe->value],
            BusinessType::Restaurant => [Module::Restaurant->value],
            BusinessType::MiniMart => [Module::Retail->value],
            BusinessType::Other => [],
        };
        if ($qrMenu) {
            $wanted[] = Module::QrMenu->value;
        }

        $plan = $tenant->subscription?->plan;
        if ($plan !== null) {
            $wanted = array_values(array_intersect($wanted, [...$plan->moduleValues(), ...$tenant->addon_modules]));
        }

        return array_values(array_unique([Module::Core->value, ...$wanted]));
    }

    public static function planAllows(Tenant $tenant, Module $module): bool
    {
        $plan = $tenant->subscription?->plan;

        return $plan === null || in_array($module->value, [...$plan->moduleValues(), ...$tenant->addon_modules], true);
    }

    private static function record(Tenant $tenant, string $step, string $as): void
    {
        $progress = $tenant->onboarding ?? [];
        $other = $as === 'done' ? 'skipped' : 'done';
        $progress[$as] = array_values(array_unique([...($progress[$as] ?? []), $step]));
        $progress[$other] = array_values(array_diff($progress[$other] ?? [], [$step]));

        $tenant->forceFill(['onboarding' => $progress])->save();
    }
}
