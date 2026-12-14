<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Models\Category;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Tenant;
use App\Services\Onboarding\SampleMenus;
use App\Services\Onboarding\SetupWizard;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;

/**
 * Wizard step 5: creates the sample items the owner kept, at the prices they set,
 * with only the categories and modifier groups those items use. Runs once.
 */
final readonly class AddStarterProducts
{
    public function __construct(private TenantContext $tenancy) {}

    /**
     * @param  array<string, int>  $selected  sample item key => USD cents
     * @return int items created
     */
    public function handle(Tenant $tenant, array $selected): int
    {
        if (($tenant->onboarding['products_added'] ?? null) !== null) {
            return 0;
        }

        $items = array_values(array_filter(
            SampleMenus::items($tenant->business_type),
            fn (array $item): bool => array_key_exists($item['key'], $selected) && $selected[$item['key']] > 0,
        ));

        return DB::transaction(fn (): int => $this->tenancy->run($tenant->id, function () use ($tenant, $items, $selected): int {
            $categoryNames = SampleMenus::categories($tenant->business_type);
            $groupSpecs = SampleMenus::groups($tenant->business_type);
            /** @var array<string, Category> $categories */
            $categories = [];
            /** @var array<string, ModifierGroup> $groups */
            $groups = [];

            foreach ($items as $sort => $item) {
                $categories[$item['category']] ??= Category::query()->create([
                    'name' => $categoryNames[$item['category']],
                    'sort' => array_search($item['category'], array_keys($categoryNames), true),
                ]);

                $product = Product::query()->create([
                    'category_id' => $categories[$item['category']]->id,
                    'name' => $item['name'],
                    'price_usd_cents' => $selected[$item['key']],
                    'sort' => $sort,
                ]);

                if ($item['sizes']) {
                    foreach (SampleMenus::sizes() as $sizeSort => [$name, $delta]) {
                        ProductVariant::query()->create(['product_id' => $product->id, 'name' => $name, 'price_delta_usd_cents' => $delta, 'sort' => $sizeSort]);
                    }
                }

                foreach ($item['groups'] as $groupSort => $key) {
                    $groups[$key] ??= $this->group($groupSpecs[$key], count($groups));
                    $product->modifierGroups()->attach($groups[$key]->id, ['sort' => $groupSort]);
                }
            }

            $tenant->forceFill(['onboarding' => [...($tenant->onboarding ?? []), 'products_added' => count($items)]])->save();
            SetupWizard::complete($tenant, 'products');

            return count($items);
        }));
    }

    /** @param  array{name: array{en: string, km: string}, min: int, max: int, required: bool, options: list<array{0: array{en: string, km: string}, 1: int}>}  $spec */
    private function group(array $spec, int $sort): ModifierGroup
    {
        $group = ModifierGroup::query()->create([
            'name' => $spec['name'], 'min_select' => $spec['min'], 'max_select' => $spec['max'], 'required' => $spec['required'], 'sort' => $sort,
        ]);

        foreach ($spec['options'] as $optionSort => [$name, $cents]) {
            Modifier::query()->create(['modifier_group_id' => $group->id, 'name' => $name, 'price_usd_cents' => $cents, 'sort' => $optionSort]);
        }

        return $group;
    }
}
