<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Tenants\CreateTenant;
use App\Data\NewTenant;
use App\Enums\BusinessType;
use App\Enums\DeviceType;
use App\Enums\Module;
use App\Enums\StaffRole;
use App\Models\Branch;
use App\Models\Category;
use App\Models\Device;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\QrCode;
use App\Models\Staff;
use App\Models\Tenant;
use App\Services\Tenancy\TenantContext;
use Illuminate\Database\Seeder;

/**
 * "Kafe Mekong" — a Phnom Penh café for local development and demos.
 *
 * Office login: owner@kafemekong.test / password
 * Staff PINs:   Sokha (manager) 1111, Dara (cashier) 1234, Bopha (waiter) 2222
 * Rate:         $1 = ៛4,100, riel rounded to ៛100
 */
class DemoCafeSeeder extends Seeder
{
    public function run(CreateTenant $createTenant, TenantContext $tenancy): void
    {
        if (Tenant::query()->where('slug', 'kafe-mekong')->exists()) {
            return;
        }

        $tenant = $createTenant->handle(new NewTenant(
            name: 'Kafe Mekong',
            slug: 'kafe-mekong',
            businessType: BusinessType::Cafe,
            modules: [Module::Cafe, Module::QrMenu],
            ownerName: 'Srey Mom',
            ownerEmail: 'owner@kafemekong.test',
            ownerPassword: 'password',
            branchName: 'Riverside (BKK1)',
            usdToKhr: 4100,
        ));

        $tenancy->run($tenant->id, function (): void {
            $branch = Branch::query()->firstOrFail();
            $branch->update([
                'address' => 'St. 51, Boeng Keng Kang 1, Phnom Penh',
                'phone' => '012 345 678',
                'receipt_header' => "Kafe Mekong\nកាហ្វេមេគង្គ",
                'receipt_footer' => "Thank you! អរគុណ!\nWi-Fi: kafemekong",
            ]);
            $second = Branch::query()->create(['name' => 'Toul Tom Poung', 'address' => 'St. 155, Phnom Penh']);

            foreach ([
                ['name' => 'Sokha', 'role' => StaffRole::Manager, 'pin' => '1111', 'branch_id' => null],
                ['name' => 'Dara', 'role' => StaffRole::Cashier, 'pin' => '1234', 'branch_id' => $branch->id],
                ['name' => 'Bopha', 'role' => StaffRole::Waiter, 'pin' => '2222', 'branch_id' => $branch->id],
                ['name' => 'Vuthy', 'role' => StaffRole::Cashier, 'pin' => '3333', 'branch_id' => $second->id],
            ] as $staff) {
                Staff::query()->create($staff);
            }

            Device::query()->create(['branch_id' => $branch->id, 'name' => 'Counter iPad', 'type' => DeviceType::Pos]);
            Device::query()->create(['branch_id' => $branch->id, 'name' => 'Kitchen screen', 'type' => DeviceType::Kitchen]);

            // QR menu at the counter: /m/kafemekongdemo (a fixed code, demo only).
            (new QrCode(['branch_id' => $branch->id, 'label' => 'Counter']))->forceFill(['code' => 'kafemekongdemo'])->save();

            $this->menu();
        });
    }

    private function menu(): void
    {
        $sugar = $this->group(['en' => 'Sugar', 'km' => 'ស្ករ'], min: 1, max: 1, required: true, modifiers: [
            [['en' => '0%', 'km' => '0%'], 0], [['en' => '25%', 'km' => '25%'], 0], [['en' => '50%', 'km' => '50%'], 0],
            [['en' => '75%', 'km' => '75%'], 0], [['en' => '100%', 'km' => '100%'], 0],
        ]);
        $ice = $this->group(['en' => 'Ice', 'km' => 'ទឹកកក'], min: 0, max: 1, required: false, modifiers: [
            [['en' => 'No ice', 'km' => 'គ្មានទឹកកក'], 0], [['en' => 'Less ice', 'km' => 'ទឹកកកតិច'], 0],
            [['en' => 'Normal ice', 'km' => 'ទឹកកកធម្មតា'], 0], [['en' => 'Extra ice', 'km' => 'ទឹកកកច្រើន'], 0],
        ]);
        $toppings = $this->group(['en' => 'Toppings', 'km' => 'គ្រឿងបន្ថែម'], min: 0, max: 3, required: false, modifiers: [
            [['en' => 'Brown sugar pearls', 'km' => 'គុជស្ករត្នោត'], 50], [['en' => 'Cheese foam', 'km' => 'ពពុះឈីស'], 75],
            [['en' => 'Grass jelly', 'km' => 'ចាហួយខ្មៅ'], 50], [['en' => 'Extra shot', 'km' => 'កាហ្វេបន្ថែម'], 50],
        ]);
        // Sizes (Regular / Large) are product variants, not modifiers.

        $menu = [
            [['en' => 'Coffee', 'km' => 'កាហ្វេ'], [
                [['en' => 'Iced Khmer coffee with milk', 'km' => 'កាហ្វេទឹកដោះគោទឹកកក'], 200, 8000, [$sugar, $ice]],
                [['en' => 'Iced Americano', 'km' => 'អាមេរិកាណូទឹកកក'], 225, null, [$sugar, $ice, $toppings]],
                [['en' => 'Iced latte', 'km' => 'ឡាតេទឹកកក'], 275, null, [$sugar, $ice, $toppings]],
                [['en' => 'Hot cappuccino', 'km' => 'កាពូឈីណូក្តៅ'], 275, null, [$sugar]],
                [['en' => 'Coconut coffee', 'km' => 'កាហ្វេដូង'], 300, null, [$sugar, $ice]],
            ]],
            [['en' => 'Tea & bubble tea', 'km' => 'តែ និងតែគុជ'], [
                [['en' => 'Brown sugar milk tea', 'km' => 'តែទឹកដោះគោស្ករត្នោត'], 250, null, [$sugar, $ice, $toppings]],
                [['en' => 'Thai milk tea', 'km' => 'តែថៃ'], 225, null, [$sugar, $ice, $toppings]],
                [['en' => 'Matcha latte', 'km' => 'ម៉ាចាឡាតេ'], 300, null, [$sugar, $ice, $toppings]],
                [['en' => 'Lemon iced tea', 'km' => 'តែក្រូចឆ្មាទឹកកក'], 175, 7000, [$sugar, $ice]],
            ]],
            [['en' => 'Smoothies & juice', 'km' => 'ក្រឡុក និងទឹកផ្លែឈើ'], [
                [['en' => 'Mango smoothie', 'km' => 'ក្រឡុកស្វាយ'], 275, null, [$sugar]],
                [['en' => 'Passion fruit soda', 'km' => 'សូដាផ្លែសាវម៉ាវ'], 250, null, [$sugar, $ice]],
                [['en' => 'Fresh coconut', 'km' => 'ដូងស្រស់'], 150, 6000, []],
            ]],
            [['en' => 'Food', 'km' => 'អាហារ'], [
                [['en' => 'Num pang (pork baguette)', 'km' => 'នំបុ័ងសាច់ជ្រូក'], 250, 10000, []],
                [['en' => 'Butter croissant', 'km' => 'នំក្រូសង់ប៊ឺ'], 175, null, []],
                [['en' => 'Banana cake', 'km' => 'នំចេក'], 150, 6000, []],
            ]],
        ];

        foreach ($menu as $categorySort => [$categoryName, $items]) {
            $category = Category::query()->create(['name' => $categoryName, 'sort' => $categorySort]);

            foreach ($items as $sort => [$name, $usdCents, $khr, $groups]) {
                $product = Product::query()->create([
                    'category_id' => $category->id,
                    'name' => $name,
                    'price_usd_cents' => $usdCents,
                    'price_khr' => $khr,
                    'sort' => $sort,
                ]);

                if ($category->sort < 3 && $khr === null) {
                    ProductVariant::query()->create(['product_id' => $product->id, 'name' => ['en' => 'Regular', 'km' => 'ធម្មតា'], 'price_delta_usd_cents' => 0, 'sort' => 0]);
                    ProductVariant::query()->create(['product_id' => $product->id, 'name' => ['en' => 'Large', 'km' => 'ធំ'], 'price_delta_usd_cents' => 50, 'sort' => 1]);
                }

                foreach ($groups as $groupSort => $group) {
                    $product->modifierGroups()->attach($group->id, ['sort' => $groupSort]);
                }
            }
        }
    }

    /**
     * @param  array<string, string>  $name
     * @param  list<array{0: array<string, string>, 1: int}>  $modifiers
     */
    private function group(array $name, int $min, int $max, bool $required, array $modifiers): ModifierGroup
    {
        $group = ModifierGroup::query()->create(['name' => $name, 'min_select' => $min, 'max_select' => $max, 'required' => $required]);

        foreach ($modifiers as $sort => [$modifierName, $priceCents]) {
            Modifier::query()->create(['modifier_group_id' => $group->id, 'name' => $modifierName, 'price_usd_cents' => $priceCents, 'sort' => $sort]);
        }

        return $group;
    }
}
