<?php

namespace Database\Factories;

use App\Models\Menu;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Menu>
 */
class MenuFactory extends Factory
{
    public function definition(): array
    {
        $title = 'Main Menu '.fake()->unique()->numberBetween(1, 9999);

        return [
            'uuid' => (string) Str::uuid(),
            'restaurant_id' => Restaurant::factory(),
            'name' => ['en' => $title, 'fr' => $title, 'ar' => 'القائمة الرئيسية'],
            'slug' => Str::slug($title),
            'is_default' => true,
            'is_active' => true,
            'display_mode' => 'standard',
        ];
    }
}
