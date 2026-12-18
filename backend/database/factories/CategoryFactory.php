<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Menu;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Category>
 */
class CategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'restaurant_id' => Restaurant::factory(),
            'menu_id' => Menu::factory(),
            'name' => [
                'en' => fake()->words(2, true),
                'fr' => fake()->words(2, true),
                'ar' => 'تصنيف الأطباق',
            ],
            'sort_order' => 1,
            'is_active' => true,
        ];
    }
}
