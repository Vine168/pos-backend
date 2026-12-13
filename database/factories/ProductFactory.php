<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        $word = ucfirst(fake()->unique()->words(2, true));

        return [
            'category_id' => Category::factory(),
            'name' => ['en' => $word, 'km' => $word],
            'price_usd_cents' => fake()->numberBetween(100, 600),
            'price_khr' => null,
            'track_stock' => false,
            'active' => true,
            'show_on_qr_menu' => true,
            'sort' => 0,
        ];
    }

    public function price(int $usdCents): static
    {
        return $this->state(['price_usd_cents' => $usdCents]);
    }
}
