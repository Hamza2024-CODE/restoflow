<?php

namespace Tests\Feature\Api\V1;

use App\Models\Role;
use App\Models\SecurityEvent;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

class DeveloperMfaAuthTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesAndPermissionsSeeder::class);
    }

    public function test_developer_without_mfa_must_enroll_mfa_and_cannot_bypass_to_portal(): void
    {
        $dev = User::factory()->developer()->create([
            'email' => 'dev.enroll@restaurantos.test',
            'password' => 'DevStrong!2026#',
            'mfa_enabled' => false,
        ]);
        $ownerRole = Role::query()->where('name', 'platform_owner')->firstOrFail();
        $dev->platformRoles()->attach($ownerRole->id);

        // Step 1: Login returns MFA setup challenge token ONLY
        $loginRes = $this->postJson('/api/v1/developer/auth/login', [
            'email' => 'dev.enroll@restaurantos.test',
            'password' => 'DevStrong!2026#',
        ]);

        $loginRes->assertOk()
            ->assertJson([
                'status' => 'mfa_setup_required',
                'requires_mfa_setup' => true,
                'requires_mfa' => true,
            ]);

        $setupToken = $loginRes->json('challenge_token');
        $secret = $loginRes->json('mfa_setup.secret');
        $this->assertNotEmpty($setupToken);
        $this->assertNotEmpty($secret);

        // Challenge/setup token MUST NOT access protected developer endpoints
        $this->withToken($setupToken)
            ->getJson('/api/v1/developer/me')
            ->assertForbidden();

        // Step 2: Confirm MFA setup with valid TOTP
        $google2fa = new Google2FA;
        $code1 = $google2fa->getCurrentOtp($secret);

        $setupRes = $this->withToken($setupToken)
            ->postJson('/api/v1/developer/auth/mfa/setup', [
                'secret' => $secret,
                'code' => $code1,
            ]);

        $setupRes->assertOk()
            ->assertJson(['mfa_enabled' => true]);
        $recoveryCodes = $setupRes->json('recovery_codes');
        $this->assertCount(8, $recoveryCodes);

        // Replay of the exact same TOTP code used in setup must fail
        $this->withToken($setupToken)
            ->postJson('/api/v1/developer/auth/mfa/verify', ['code' => $code1])
            ->assertUnprocessable();

        // Step 3: Verify MFA using one-time recovery code to obtain operational token
        $verifyRes = $this->withToken($setupToken)
            ->postJson('/api/v1/developer/auth/mfa/verify', ['code' => $recoveryCodes[0]]);

        $verifyRes->assertOk()
            ->assertJson(['status' => 'authenticated']);

        $operationalToken = $verifyRes->json('token');

        // Reusing same single-use recovery code must fail
        $reloginRes = $this->postJson('/api/v1/developer/auth/login', [
            'email' => 'dev.enroll@restaurantos.test',
            'password' => 'DevStrong!2026#',
        ]);
        $this->app['auth']->forgetGuards();
        $this->withToken($reloginRes->json('challenge_token'))
            ->postJson('/api/v1/developer/auth/mfa/verify', ['code' => $recoveryCodes[0]])
            ->assertUnprocessable();

        // Operational token succeeds against developer endpoints
        $this->app['auth']->forgetGuards();
        $this->withToken($operationalToken)
            ->getJson('/api/v1/developer/me')
            ->assertOk()
            ->assertJsonPath('user.email', 'dev.enroll@restaurantos.test');

        $this->withToken($operationalToken)
            ->getJson('/api/v1/developer/system/health')
            ->assertOk()
            ->assertJsonStructure(['php_version', 'laravel_version', 'counts']);
    }

    public function test_tenant_user_is_blocked_from_developer_portal_and_logged(): void
    {
        $tenantUser = User::factory()->create([
            'email' => 'tenant@restaurant.test',
            'password' => 'TenantStrong!2026',
        ]);

        $this->postJson('/api/v1/developer/auth/login', [
            'email' => 'tenant@restaurant.test',
            'password' => 'TenantStrong!2026',
        ])->assertUnprocessable();

        $this->assertDatabaseHas('security_events', [
            'event_type' => 'invalid_login_scope',
            'user_id' => $tenantUser->id,
        ]);

        $token = $tenantUser->createToken('web-session', ['app:web'])->plainTextToken;
        $this->withToken($token)
            ->getJson('/api/v1/developer/me')
            ->assertForbidden();

        $this->assertTrue(
            SecurityEvent::query()
                ->where('event_type', 'privilege_escalation_attempt')
                ->where('user_id', $tenantUser->id)
                ->exists()
        );
    }

    public function test_repeated_failed_logins_lock_developer_account(): void
    {
        $dev = User::factory()->developer()->create([
            'email' => 'locked.dev@restaurantos.test',
            'password' => 'CorrectPass!2026',
            'mfa_enabled' => true,
            'mfa_secret' => 'JBSWY3DPEHPK3PXP',
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/developer/auth/login', [
                'email' => 'locked.dev@restaurantos.test',
                'password' => 'WrongPassword!',
            ])->assertUnprocessable();
        }

        // Even the right password is now blocked during lockout
        $this->postJson('/api/v1/developer/auth/login', [
            'email' => 'locked.dev@restaurantos.test',
            'password' => 'CorrectPass!2026',
        ])->assertUnprocessable();

        $this->assertDatabaseHas('security_events', [
            'event_type' => 'account_temporarily_locked',
            'user_id' => $dev->id,
        ]);
    }
}
