<?php

namespace Database\Factories;

use App\Enums\RestaurantStatus;
use App\Models\Restaurant;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Restaurant>
 */
class RestaurantFactory extends Factory
{
    public function definition(): array
    {
        $name = fake()->company().' Bistro';

        return [
            'uuid' => (string) Str::uuid(),
            'slug' => Str::slug($name).'-'.fake()->unique()->numberBetween(100, 9999),
            'name' => $name,
            'translations' => [
                'en' => ['name' => $name, 'description' => 'Contemporary culinary dining'],
                'fr' => ['name' => $name, 'description' => 'Restauration contemporaine'],
                'ar' => ['name' => $name, 'description' => 'مطبخ عصري ومميز'],
            ],
            'email' => fake()->unique()->companyEmail(),
            'phone' => '+21355'.fake()->numerify('#######'),
            'address_line' => fake()->streetAddress(),
            'city' => fake()->city(),
            'country_code' => 'DZ',
            'currency_code' => 'DZD',
            'currency_minor_unit' => 2,
            'default_locale' => 'en',
            'timezone' => 'Africa/Algiers',
            'status' => RestaurantStatus::ACTIVE,
            'approved_at' => now(),
        ];
    }

    public function pending(): static
    {
        return $this->state(fn () => [
            'status' => RestaurantStatus::PENDING_APPROVAL,
            'approved_at' => null,
        ]);
    }
}
