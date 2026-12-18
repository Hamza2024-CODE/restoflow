<?php

namespace App\Console\Commands;

use App\Enums\AccountScope;
use App\Enums\UserStatus;
use App\Models\Role;
use App\Models\User;
use App\Services\MfaService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BootstrapDeveloperCommand extends Command
{
    protected $signature = 'ros:bootstrap-developer
        {--email= : Developer email address}
        {--name=Platform Owner : Developer display name}
        {--password= : Strong password (prompts interactively if omitted)}';

    protected $description = 'Provision a platform developer owner account with mandatory MFA secret.';

    public function handle(MfaService $mfa): int
    {
        $email = mb_strtolower((string) ($this->option('email') ?: $this->ask('Developer email')));
        $name = (string) $this->option('name');
        $password = (string) ($this->option('password') ?: $this->secret('Developer password (min 12 chars)'));

        if (strlen($password) < 12) {
            $this->error('Password must be at least 12 characters.');

            return self::FAILURE;
        }

        $role = Role::query()->where('name', 'platform_owner')->first();
        if (! $role) {
            $this->error('Roles are not seeded. Run php artisan db:seed --class=RolesAndPermissionsSeeder first.');

            return self::FAILURE;
        }

        $secret = $mfa->generateSecret();
        $recoveryCodes = [];
        for ($i = 0; $i < 8; $i++) {
            $recoveryCodes[] = strtoupper(Str::random(4).'-'.Str::random(4));
        }

        $user = DB::transaction(function () use ($email, $name, $password, $role, $secret, $recoveryCodes) {
            $user = User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => $password,
                    'account_scope' => AccountScope::PLATFORM_DEVELOPER,
                    'status' => UserStatus::ACTIVE,
                    'locale' => 'en',
                    'mfa_enabled' => true,
                    'mfa_secret' => $secret,
                    'mfa_recovery_codes' => $recoveryCodes,
                    'mfa_confirmed_at' => now(),
                ]
            );

            $user->platformRoles()->syncWithoutDetaching([$role->id => ['assigned_by' => $user->id]]);

            return $user;
        });

        $this->info("Developer account provisioned: {$user->email}");
        $this->line('TOTP Secret: '.$secret);
        $this->line('Provisioning URI: '.$mfa->provisioningUri($user, $secret));
        $this->line('Recovery Codes: '.implode(', ', $recoveryCodes));

        return self::SUCCESS;
    }
}
