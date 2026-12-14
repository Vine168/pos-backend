<?php

declare(strict_types=1);

namespace App\Services\Onboarding;

use App\Enums\BusinessType;

/**
 * Starter menus the setup wizard offers for each business type. The owner unticks
 * what they don't sell and fixes prices before anything is created.
 *
 * Khmer names were written by Claude and need review by a native speaker.
 *
 * @phpstan-type SampleGroup array{name: array{en: string, km: string}, min: int, max: int, required: bool, options: list<array{0: array{en: string, km: string}, 1: int}>}
 * @phpstan-type SampleItem array{key: string, name: array{en: string, km: string}, category: string, price_usd_cents: int, sizes: bool, groups: list<string>}
 */
final class SampleMenus
{
    private const array SIZES = [
        [['en' => 'M', 'km' => 'M'], 0],
        [['en' => 'L', 'km' => 'L'], 50],
    ];

    /** @return array<string, array{en: string, km: string}> category key => name */
    public static function categories(BusinessType $type): array
    {
        return match (self::kind($type)) {
            'cafe' => [
                'coffee' => ['en' => 'Coffee', 'km' => 'កាហ្វេ'],
                'milk_tea' => ['en' => 'Milk tea', 'km' => 'តែទឹកដោះគោ'],
                'juice' => ['en' => 'Juice & smoothie', 'km' => 'ទឹកផ្លែឈើ និងក្រឡុក'],
                'bakery' => ['en' => 'Bakery', 'km' => 'នំ'],
            ],
            'restaurant' => [
                'rice' => ['en' => 'Rice & noodles', 'km' => 'បាយ និងមី'],
                'khmer' => ['en' => 'Khmer dishes', 'km' => 'ម្ហូបខ្មែរ'],
                'grill' => ['en' => 'Grill', 'km' => 'អាំង'],
                'drinks' => ['en' => 'Drinks', 'km' => 'ភេសជ្ជៈ'],
            ],
            'retail' => [
                'drinks' => ['en' => 'Drinks', 'km' => 'ភេសជ្ជៈ'],
                'snacks' => ['en' => 'Snacks', 'km' => 'អាហារសម្រន់'],
                'grocery' => ['en' => 'Grocery', 'km' => 'គ្រឿងទេស'],
                'household' => ['en' => 'Household', 'km' => 'របស់ប្រើប្រាស់ក្នុងផ្ទះ'],
            ],
            default => [],
        };
    }

    /** @return array<string, SampleGroup> group key => group */
    public static function groups(BusinessType $type): array
    {
        return match (self::kind($type)) {
            'cafe' => [
                'sugar' => ['name' => ['en' => 'Sugar level', 'km' => 'កម្រិតស្ករ'], 'min' => 1, 'max' => 1, 'required' => true, 'options' => [
                    [['en' => '0%', 'km' => '0%'], 0], [['en' => '25%', 'km' => '25%'], 0], [['en' => '50%', 'km' => '50%'], 0],
                    [['en' => '70%', 'km' => '70%'], 0], [['en' => '100%', 'km' => '100%'], 0],
                ]],
                'ice' => ['name' => ['en' => 'Ice level', 'km' => 'កម្រិតទឹកកក'], 'min' => 1, 'max' => 1, 'required' => true, 'options' => [
                    [['en' => 'No ice', 'km' => 'គ្មានទឹកកក'], 0], [['en' => 'Less', 'km' => 'តិច'], 0],
                    [['en' => 'Normal', 'km' => 'ធម្មតា'], 0], [['en' => 'Extra', 'km' => 'ច្រើន'], 0],
                ]],
                'toppings' => ['name' => ['en' => 'Toppings', 'km' => 'គ្រឿងបន្ថែម'], 'min' => 0, 'max' => 3, 'required' => false, 'options' => [
                    [['en' => 'Pearls', 'km' => 'គុជ'], 50], [['en' => 'Jelly', 'km' => 'ចាហួយ'], 50],
                    [['en' => 'Cheese foam', 'km' => 'ពពុះឈីស'], 75], [['en' => 'Pudding', 'km' => 'ពុឌីង'], 50],
                ]],
                'milk' => ['name' => ['en' => 'Milk type', 'km' => 'ប្រភេទទឹកដោះគោ'], 'min' => 0, 'max' => 1, 'required' => false, 'options' => [
                    [['en' => 'Fresh milk', 'km' => 'ទឹកដោះគោស្រស់'], 0], [['en' => 'Condensed milk', 'km' => 'ទឹកដោះគោខាប់'], 0],
                    [['en' => 'Oat milk', 'km' => 'ទឹកដោះស្រូវ'], 50],
                ]],
            ],
            'restaurant' => [
                'spice' => ['name' => ['en' => 'Spice level', 'km' => 'កម្រិតហឹរ'], 'min' => 0, 'max' => 1, 'required' => false, 'options' => [
                    [['en' => 'Not spicy', 'km' => 'មិនហឹរ'], 0], [['en' => 'Mild', 'km' => 'ហឹរតិច'], 0], [['en' => 'Spicy', 'km' => 'ហឹរ'], 0],
                ]],
                'extras' => ['name' => ['en' => 'Extras', 'km' => 'បន្ថែម'], 'min' => 0, 'max' => 2, 'required' => false, 'options' => [
                    [['en' => 'Fried egg', 'km' => 'ពងទាចៀន'], 50], [['en' => 'Extra rice', 'km' => 'បាយបន្ថែម'], 50],
                ]],
            ],
            default => [],
        };
    }

    /** @return list<SampleItem> */
    public static function items(BusinessType $type): array
    {
        $rows = match (self::kind($type)) {
            'cafe' => [
                ['iced_milk_coffee', 'Iced Milk Coffee', 'កាហ្វេទឹកដោះគោទឹកកក', 'coffee', 175, true, ['sugar', 'ice']],
                ['iced_latte', 'Iced Latte', 'កាហ្វេឡាតេទឹកកក', 'coffee', 225, true, ['sugar', 'ice', 'milk']],
                ['iced_americano', 'Iced Americano', 'អាមេរិកាណូទឹកកក', 'coffee', 150, true, ['sugar', 'ice']],
                ['coconut_coffee', 'Coconut Coffee', 'កាហ្វេដូង', 'coffee', 250, false, ['sugar', 'ice']],
                ['hot_latte', 'Hot Latte', 'កាហ្វេឡាតេក្តៅ', 'coffee', 200, false, ['sugar', 'milk']],
                ['cappuccino', 'Cappuccino', 'កាពូឈីណូ', 'coffee', 225, false, ['sugar', 'milk']],
                ['espresso', 'Espresso', 'អេសប្រេសូ', 'coffee', 150, false, []],
                ['mocha', 'Iced Mocha', 'ម៉ូកាទឹកកក', 'coffee', 250, true, ['sugar', 'ice']],
                ['brown_sugar_bubble_tea', 'Brown Sugar Bubble Tea', 'តែគុជស្ករត្នោត', 'milk_tea', 225, true, ['sugar', 'ice', 'toppings']],
                ['taro_milk_tea', 'Taro Milk Tea', 'តែត្រាវទឹកដោះគោ', 'milk_tea', 225, true, ['sugar', 'ice', 'toppings']],
                ['thai_milk_tea', 'Thai Milk Tea', 'តែថៃទឹកដោះគោ', 'milk_tea', 200, true, ['sugar', 'ice', 'toppings']],
                ['matcha_latte', 'Matcha Latte', 'តែបៃតងឡាតេ', 'milk_tea', 250, true, ['sugar', 'ice', 'milk']],
                ['green_milk_tea', 'Green Milk Tea', 'តែបៃតងទឹកដោះគោ', 'milk_tea', 200, true, ['sugar', 'ice', 'toppings']],
                ['lemon_tea', 'Lemon Iced Tea', 'តែក្រូចឆ្មាទឹកកក', 'milk_tea', 150, true, ['sugar', 'ice']],
                ['lime_juice', 'Lime Juice', 'ទឹកក្រូចឆ្មា', 'juice', 125, false, ['sugar', 'ice']],
                ['mango_smoothie', 'Mango Smoothie', 'ស្មូធីស្វាយ', 'juice', 250, false, ['sugar']],
                ['passion_soda', 'Passion Fruit Soda', 'សូដាផ្លែសាវម៉ាវ', 'juice', 200, false, ['sugar', 'ice']],
                ['orange_juice', 'Orange Juice', 'ទឹកក្រូច', 'juice', 200, false, ['ice']],
                ['fresh_coconut', 'Fresh Coconut', 'ដូងស្រស់', 'juice', 150, false, []],
                ['croissant', 'Croissant', 'ក្រូស្សង់', 'bakery', 175, false, []],
                ['num_pang', 'Num Pang Pâté', 'នំប៉័ងប៉ាតេ', 'bakery', 200, false, []],
                ['banana_cake', 'Banana Cake', 'នំចេក', 'bakery', 150, false, []],
                ['chocolate_muffin', 'Chocolate Muffin', 'នំម៉ាហ្វីនសូកូឡា', 'bakery', 175, false, []],
                ['cookie', 'Cookie', 'នំឃុកឃី', 'bakery', 100, false, []],
            ],
            'restaurant' => [
                ['fried_rice', 'Fried rice with chicken', 'បាយឆាសាច់មាន់', 'rice', 250, false, ['spice', 'extras']],
                ['bai_sach_chrouk', 'Pork and rice', 'បាយសាច់ជ្រូក', 'rice', 200, false, ['extras']],
                ['kuy_teav', 'Kuy teav', 'គុយទាវ', 'rice', 250, false, ['spice']],
                ['nom_banh_chok', 'Nom banh chok', 'នំបញ្ចុក', 'rice', 200, false, ['spice']],
                ['fried_noodles', 'Fried noodles with beef', 'មីឆាសាច់គោ', 'rice', 275, false, ['spice', 'extras']],
                ['lok_lak', 'Beef lok lak', 'ឡុកឡាក់សាច់គោ', 'khmer', 450, false, ['spice', 'extras']],
                ['fish_amok', 'Fish amok', 'អាម៉ុកត្រី', 'khmer', 500, false, ['spice']],
                ['samlor_korko', 'Samlor korko', 'សម្លកកូរ', 'khmer', 400, false, ['spice']],
                ['lemongrass_chicken', 'Lemongrass chicken', 'មាន់ឆាគ្រឿង', 'khmer', 400, false, ['spice']],
                ['morning_glory', 'Stir-fried morning glory', 'ត្រកួនឆា', 'khmer', 250, false, ['spice']],
                ['pork_ribs', 'Grilled pork ribs', 'ឆ្អឹងជំនីជ្រូកអាំង', 'grill', 600, false, ['spice']],
                ['beef_skewers', 'Beef skewers', 'សាច់គោចង្កាក់', 'grill', 300, false, ['spice']],
                ['grilled_fish', 'Grilled fish', 'ត្រីអាំង', 'grill', 550, false, ['spice']],
                ['steamed_rice', 'Steamed rice', 'បាយស', 'rice', 50, false, []],
                ['iced_tea', 'Iced tea', 'តែទឹកកក', 'drinks', 50, false, []],
                ['soft_drink', 'Soft drink', 'ភេសជ្ជៈកំប៉ុង', 'drinks', 100, false, []],
                ['beer', 'Draught beer', 'ស្រាបៀរ', 'drinks', 150, false, []],
                ['water', 'Water', 'ទឹកសុទ្ធ', 'drinks', 50, false, []],
            ],
            'retail' => [
                ['water_500', 'Water 500 ml', 'ទឹកសុទ្ធ ៥០០ មល', 'drinks', 50, false, []],
                ['soft_drink_can', 'Soft drink can', 'ភេសជ្ជៈកំប៉ុង', 'drinks', 75, false, []],
                ['beer_can', 'Beer can', 'ស្រាបៀរកំប៉ុង', 'drinks', 100, false, []],
                ['energy_drink', 'Energy drink', 'ភេសជ្ជៈប៉ូវកម្លាំង', 'drinks', 75, false, []],
                ['bottled_coffee', 'Bottled iced coffee', 'កាហ្វេដប', 'drinks', 100, false, []],
                ['instant_noodles', 'Instant noodles', 'មីកញ្ចប់', 'snacks', 50, false, []],
                ['potato_chips', 'Potato chips', 'ដំឡូងបារាំងចៀន', 'snacks', 100, false, []],
                ['biscuits', 'Biscuits', 'នំប៊ីសគី', 'snacks', 125, false, []],
                ['chocolate_bar', 'Chocolate bar', 'សូកូឡា', 'snacks', 150, false, []],
                ['rice_1kg', 'Rice 1 kg', 'អង្ករ ១ គីឡូ', 'grocery', 150, false, []],
                ['eggs_10', 'Eggs (10)', 'ពងមាន់ ១០ គ្រាប់', 'grocery', 175, false, []],
                ['cooking_oil', 'Cooking oil 1 L', 'ប្រេងឆា ១ លីត្រ', 'grocery', 250, false, []],
                ['fish_sauce', 'Fish sauce', 'ទឹកត្រី', 'grocery', 125, false, []],
                ['sugar_1kg', 'Sugar 1 kg', 'ស្ករស ១ គីឡូ', 'grocery', 125, false, []],
                ['tissues', 'Tissues', 'ក្រដាសអនាម័យ', 'household', 100, false, []],
                ['soap', 'Soap', 'សាប៊ូ', 'household', 125, false, []],
                ['toothpaste', 'Toothpaste', 'ថ្នាំដុសធ្មេញ', 'household', 200, false, []],
                ['detergent', 'Washing powder', 'ម្សៅសាប៊ូ', 'household', 350, false, []],
            ],
            default => [],
        };

        return array_map(fn (array $r): array => [
            'key' => $r[0],
            'name' => ['en' => $r[1], 'km' => $r[2]],
            'category' => $r[3],
            'price_usd_cents' => $r[4],
            'sizes' => $r[5],
            'groups' => $r[6],
        ], $rows);
    }

    /** @return list<array{0: array{en: string, km: string}, 1: int}> sizes added to items with `sizes` (name, extra USD cents) */
    public static function sizes(): array
    {
        return self::SIZES;
    }

    private static function kind(BusinessType $type): string
    {
        return match ($type) {
            BusinessType::Cafe, BusinessType::BubbleTea => 'cafe',
            BusinessType::Restaurant => 'restaurant',
            BusinessType::MiniMart => 'retail',
            BusinessType::Other => 'none',
        };
    }
}
