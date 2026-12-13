<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Category;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    public function definition(): array
    {
        $word = ucfirst(fake()->unique()->word());

        return ['name' => ['en' => $word, 'km' => $word], 'sort' => 0, 'active' => true];
    }
}
