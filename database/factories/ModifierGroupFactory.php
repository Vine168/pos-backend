<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ModifierGroup;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ModifierGroup>
 */
class ModifierGroupFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => ['en' => 'Toppings', 'km' => 'គ្រឿងបន្ថែម'],
            'min_select' => 0,
            'max_select' => 3,
            'required' => false,
            'sort' => 0,
        ];
    }
}
