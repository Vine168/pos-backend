<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Plans\Pages;

use App\Enums\Module;
use App\Filament\Admin\Resources\Plans\PlanResource;
use App\Models\Plan;
use App\Models\Tenant;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;

/** Admin-Plans: the plans, then which modules each plan includes and how many clients use them. */
class ManagePlans extends ManageRecords
{
    protected static string $resource = PlanResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('admin.nav.plans');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('admin.plans.new'))];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
            View::make('admin.modules')->viewData(fn (): array => ['modules' => self::modules()]),
        ]);
    }

    /** @return list<array{module: Module, plans: list<string>, clients: int}> */
    public static function modules(): array
    {
        $plans = Plan::query()->where('active', true)->orderBy('sort')->get();
        $tenants = Tenant::query()->get(['id', 'modules']);

        return array_map(fn (Module $module): array => [
            'module' => $module,
            'plans' => $plans->filter(fn (Plan $p): bool => in_array($module->value, $p->moduleValues(), true))->map(fn (Plan $p): string => (string) $p->translate('name'))->values()->all(),
            'clients' => $tenants->filter(fn (Tenant $t): bool => $t->hasModule($module))->count(),
        ], Module::cases());
    }
}
