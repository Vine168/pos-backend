<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Product;
use App\Models\ProductVariant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ProductVariant>
 */
class ProductVariantFactory extends Factory
{
    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'name' => ['en' => 'Large', 'km' => 'ធំ'],
            'price_delta_usd_cents' => 50,
            'sort' => 0,
            'active' => true,
        ];
    }
}
