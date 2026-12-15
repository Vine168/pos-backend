<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Plans\Pages;

use App\Enums\Module;
use App\Filament\Admin\Resources\Plans\PlanResource;
use App\Filament\Support\Fields;
use App\Models\ModulePrice;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\ModuleAddons;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Log;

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

    /** @return list<array{module: Module, plans: list<string>, clients: int, addon_clients: int, price: ModulePrice|null}> */
    public static function modules(): array
    {
        $plans = Plan::query()->where('active', true)->orderBy('sort')->get();
        $tenants = Tenant::query()->get(['id', 'modules', 'addon_modules']);
        $prices = app(ModuleAddons::class)->prices();

        return array_map(fn (Module $module): array => [
            'module' => $module,
            'plans' => $plans->filter(fn (Plan $p): bool => in_array($module->value, $p->moduleValues(), true))->map(fn (Plan $p): string => (string) $p->translate('name'))->values()->all(),
            'clients' => $tenants->filter(fn (Tenant $t): bool => $t->hasModule($module))->count(),
            'addon_clients' => $tenants->filter(fn (Tenant $t): bool => in_array($module->value, $t->addon_modules, true))->count(),
            'price' => $prices->get($module->value),
        ], Module::cases());
    }

    /** A module's add-on price: sold on top of any plan that doesn't include it. */
    public function modulePriceAction(): Action
    {
        return Action::make('modulePrice')
            ->label(fn (array $arguments): string => isset(app(ModuleAddons::class)->prices()[$arguments['module'] ?? '']) ? __('admin.plans.edit_price') : __('admin.plans.set_price'))
            ->icon(Heroicon::OutlinedTag)
            ->color('gray')
            ->size('sm')
            ->modalHeading(fn (array $arguments): string => __('admin.plans.price_title', ['module' => Module::tryFrom($arguments['module'] ?? '')?->label() ?? '']))
            ->modalDescription(__('admin.plans.price_help'))
            ->fillForm(function (array $arguments): array {
                $price = app(ModuleAddons::class)->prices()->get($arguments['module'] ?? '');

                return ['price_usd_cents' => $price?->price_usd_cents, 'active' => $price->active ?? true];
            })
            ->schema([
                Fields::usd('price_usd_cents')->label(__('admin.plans.addon_price'))->suffix(__('admin.plans.per_month')),
                Toggle::make('active')->label(__('admin.plans.offered'))->helperText(__('admin.plans.offered_help')),
            ])
            ->action(function (array $data, array $arguments): void {
                $module = Module::tryFrom($arguments['module'] ?? '');
                if ($module === null || $module === Module::Core) {
                    return;
                }

                $price = ModulePrice::query()->updateOrCreate(['module' => $module->value], [
                    'price_usd_cents' => (int) $data['price_usd_cents'],
                    'active' => (bool) $data['active'],
                ]);
                $user = auth()->user();
                Log::info('module_price.changed', ['module' => $module->value, 'price_usd_cents' => $price->price_usd_cents, 'active' => $price->active, 'by' => $user instanceof User ? $user->id : null]);
                Notification::make()->success()->title(__('admin.plans.price_saved'))->send();
            });
    }
}
