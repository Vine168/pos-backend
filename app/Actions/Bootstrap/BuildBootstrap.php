<?php

declare(strict_types=1);

namespace App\Actions\Bootstrap;

use App\Data\BootstrapData;
use App\Enums\Module;
use App\Models\Category;
use App\Models\Device;
use App\Models\DiningTable;
use App\Models\ExchangeRate;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\Staff;
use App\Models\StockLevel;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\Date;

/**
 * Builds the offline data set for a device's branch. Child changes (variants,
 * modifiers, branch settings, modifier links) touch their parent, so a parent's
 * updated_at is enough to detect changes for `updated_since`.
 */
final readonly class BuildBootstrap
{
    public function handle(Device $device, ?CarbonImmutable $since = null): BootstrapData
    {
        $serverTime = CarbonImmutable::instance(Date::now());
        $device->loadMissing('tenant', 'branch');
        $branch = $device->branch;

        return new BootstrapData(
            serverTime: $serverTime,
            since: $since,
            tenant: $device->tenant,
            branch: $branch,
            device: $device,
            exchangeRate: ExchangeRate::current(),
            categories: $this->changed(Category::query(), $since)->orderBy('sort')->orderBy('id')->get(),
            products: $this->changed(Product::query(), $since)
                ->with([
                    'variants' => fn (HasMany $q) => $since === null ? $q->where('active', true) : $q,
                    'modifierGroups:id',
                    'branchSettings' => fn (HasMany $q) => $q->where('branch_id', $branch->id),
                ])
                ->orderBy('sort')->orderBy('id')->get(),
            modifierGroups: $this->changed(ModifierGroup::query(), $since, activeColumn: null)
                ->with(['modifiers' => fn (HasMany $q) => $since === null ? $q->where('active', true) : $q])
                ->orderBy('sort')->orderBy('id')->get(),
            staff: $this->changed(Staff::query()->forBranch($branch->id), $since)->orderBy('name')->get(),
            deleted: $since === null ? [] : [
                'categories' => $this->deletedIds(Category::query(), $since),
                'products' => $this->deletedIds(Product::query(), $since),
                'modifier_groups' => $this->deletedIds(ModifierGroup::query(), $since),
                'staff' => $this->deletedIds(Staff::query()->forBranch($branch->id), $since),
                'tables' => $this->deletedIds(DiningTable::query()->where('branch_id', $branch->id), $since),
            ],
            tables: $device->tenant->hasModule(Module::Restaurant)
                ? $this->changed(DiningTable::query()->where('branch_id', $branch->id), $since)->orderBy('sort')->orderBy('name')->get()
                : new Collection,
            stock: $device->tenant->hasModule(Module::Retail)
                ? StockLevel::query()->where('branch_id', $branch->id)
                    ->when($since !== null, fn (Builder $q) => $q->where('updated_at', '>', $since))
                    ->orderBy('product_id')->orderByRaw('variant_id asc nulls first')->get()
                : new Collection,
        );
    }

    /**
     * Full sync: active, non-deleted rows. Delta: every row updated after $since.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private function changed(Builder $query, ?CarbonImmutable $since, ?string $activeColumn = 'active'): Builder
    {
        if ($since === null) {
            return $activeColumn === null ? $query : $query->where($activeColumn, true);
        }

        return $query->where('updated_at', '>', $since);
    }

    /**
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return list<int>
     */
    private function deletedIds(Builder $query, CarbonImmutable $since): array
    {
        return array_values(array_map('intval', $query
            ->withoutGlobalScope(SoftDeletingScope::class)
            ->where('deleted_at', '>', $since)
            ->pluck('id')
            ->all()));
    }
}
