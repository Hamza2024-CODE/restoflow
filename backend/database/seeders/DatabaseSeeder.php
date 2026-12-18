<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            PlanSeeder::class,
            MenuThemeSeeder::class,
            PlatformSettingsSeeder::class,
        ]);

        if (app()->environment(['local', 'testing'])) {
            $this->call(DemoEnvironmentSeeder::class);
        }
    }
}
