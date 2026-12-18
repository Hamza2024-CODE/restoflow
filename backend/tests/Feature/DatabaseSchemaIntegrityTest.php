<?php

namespace Tests\Feature;

use App\Enums\AccountScope;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DatabaseSchemaIntegrityTest extends TestCase
{
    use RefreshDatabase;

    public function test_core_seeders_and_developer_bootstrap_command_work_cleanly(): void
    {
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('roles', ['name' => 'platform_owner', 'guard_scope' => 'platform']);
        $this->assertDatabaseHas('roles', ['name' => 'restaurant_owner', 'guard_scope' => 'restaurant']);
        $this->assertDatabaseHas('roles', ['name' => 'kitchen_staff', 'guard_scope' => 'restaurant']);
        $this->assertDatabaseHas('plans', ['code' => 'free_trial']);
        $this->assertDatabaseHas('plans', ['code' => 'professional']);
        $this->assertDatabaseHas('menu_themes', ['code' => 'atelier_editorial']);

        $this->artisan('ros:bootstrap-developer', [
            '--email' => 'architect@restaurantos.test',
            '--name' => 'Lead Architect',
            '--password' => 'ArchitectStrong!2026',
        ])->assertSuccessful();

        $this->assertDatabaseHas('users', [
            'email' => 'architect@restaurantos.test',
            'account_scope' => AccountScope::PLATFORM_DEVELOPER->value,
            'mfa_enabled' => true,
        ]);

        $this->assertGreaterThanOrEqual(8, DB::table('roles')->count());
        $this->assertGreaterThanOrEqual(30, DB::table('permissions')->count());
    }
}
