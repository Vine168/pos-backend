<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Branch;
use App\Models\Category;
use App\Models\Device;
use App\Models\DiningTable;
use App\Models\ExchangeRate;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\Staff;
use App\Models\StockLevel;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Everything a POS needs to work offline. With `since` set it is a delta:
 * collections hold only records changed after `since` (including inactive
 * ones) and `deleted` lists ids removed since then.
 */
final readonly class BootstrapData
{
    /**
     * @param  Collection<int, Category>  $categories
     * @param  Collection<int, Product>  $products
     * @param  Collection<int, ModifierGroup>  $modifierGroups
     * @param  Collection<int, Staff>  $staff
     * @param  Collection<int, DiningTable>  $tables
     * @param  Collection<int, StockLevel>  $stock
     * @param  array<string, list<int>>  $deleted
     */
    public function __construct(
        public CarbonImmutable $serverTime,
        public ?CarbonImmutable $since,
        public Tenant $tenant,
        public Branch $branch,
        public Device $device,
        public ?ExchangeRate $exchangeRate,
        public Collection $categories,
        public Collection $products,
        public Collection $modifierGroups,
        public Collection $staff,
        public array $deleted,
        public Collection $tables = new Collection,
        public Collection $stock = new Collection,
    ) {}
}
