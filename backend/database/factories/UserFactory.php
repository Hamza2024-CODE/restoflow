<?php

namespace Database\Factories;

use App\Enums\AccountScope;
use App\Enums\UserStatus;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'uuid' => (string) Str::uuid(),
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '+21355'.fake()->numerify('#######'),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('StrongPass!2026'),
            'account_scope' => AccountScope::TENANT_MEMBER,
            'status' => UserStatus::ACTIVE,
            'locale' => 'en',
            'mfa_enabled' => false,
            'remember_token' => Str::random(10),
        ];
    }

    public function developer(): static
    {
        return $this->state(fn () => [
            'account_scope' => AccountScope::PLATFORM_DEVELOPER,
        ]);
    }

    public function unverified(): static
    {
        return $this->state(fn () => [
            'email_verified_at' => null,
        ]);
    }
}
