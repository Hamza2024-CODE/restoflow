<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'restaurant_id' => Restaurant::factory(),
            'category_id' => Category::factory(),
            'name' => [
                'en' => fake()->words(3, true),
                'fr' => fake()->words(3, true),
                'ar' => 'طبق مميز',
            ],
            'description' => [
                'en' => fake()->sentence(),
                'fr' => fake()->sentence(),
                'ar' => 'وصف الطبق المحضر طازجا.',
            ],
            'base_price_minor' => fake()->numberBetween(50000, 350000),
            'prep_time_minutes' => 15,
            'is_available' => true,
            'is_featured' => false,
            'sort_order' => 1,
        ];
    }
}
