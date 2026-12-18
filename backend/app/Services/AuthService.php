<?php

namespace App\Services;

use App\Enums\AccountScope;
use App\Enums\ClientApp;
use App\Enums\MembershipStatus;
use App\Enums\RestaurantStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserStatus;
use App\Models\ApiTokenSession;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\RestaurantSetting;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthService
{
    public function __construct(
        private readonly SecurityAuditService $audit,
        private readonly MfaService $mfa,
    ) {}

    /**
     * Step 1 of Developer Authentication: validates password and issues either an MFA challenge or MFA setup token.
     * Full operational developer access is NEVER granted until MFA verification passes.
     */
    public function loginDeveloper(string $email, string $password, Request $request): array
    {
        $user = User::query()->where('email', mb_strtolower($email))->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            $this->audit->recordLoginAttempt($email, 'developer', false, $user, 'invalid_credentials', $request);
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        if (! $user->isPlatformDeveloper()) {
            $this->audit->recordLoginAttempt($email, 'developer', false, $user, 'invalid_account_scope', $request);
            $this->audit->recordSecurityEvent('invalid_login_scope', 'high', $user, null, $request, [
                'attempted_context' => 'developer',
                'actual_scope' => $user->account_scope?->value,
            ]);
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        if ($this->audit->isAccountLocked($user)) {
            $this->audit->recordLoginAttempt($email, 'developer', false, $user, 'account_locked_or_suspended', $request);
            throw ValidationException::withMessages([
                'email' => ['Account is suspended or temporarily locked.'],
            ]);
        }

        $ttl = (int) config('restaurant_os.security.mfa_challenge_ttl_minutes', 10);

        if (! $user->mfa_enabled) {
            $secret = $this->mfa->generateSecret();
            $token = $user->createToken('developer-mfa-setup', ['mfa:setup', 'mfa:challenge'], now()->addMinutes($ttl));

            ApiTokenSession::create([
                'token_id' => $token->accessToken->id,
                'user_id' => $user->id,
                'client_app' => ClientApp::WEB->value,
                'device_name' => 'developer-portal',
                'ip_address' => $request->ip(),
                'mfa_verified' => false,
                'last_active_at' => now(),
            ]);

            return [
                'status' => 'mfa_setup_required',
                'requires_mfa_setup' => true,
                'requires_mfa' => true,
                'challenge_token' => $token->plainTextToken,
                'mfa_setup' => [
                    'secret' => $secret,
                    'otpauth_uri' => $this->mfa->provisioningUri($user, $secret),
                ],
            ];
        }

        $token = $user->createToken('developer-mfa-challenge', ['mfa:challenge'], now()->addMinutes($ttl));

        ApiTokenSession::create([
            'token_id' => $token->accessToken->id,
            'user_id' => $user->id,
            'client_app' => ClientApp::WEB->value,
            'device_name' => 'developer-portal',
            'ip_address' => $request->ip(),
            'mfa_verified' => false,
            'last_active_at' => now(),
        ]);

        return [
            'status' => 'mfa_challenge_required',
            'requires_mfa_setup' => false,
            'requires_mfa' => true,
            'challenge_token' => $token->plainTextToken,
        ];
    }

    /**
     * Step 2 of Developer Authentication: verifies TOTP/recovery code and exchanges challenge token for operational platform token.
     */
    public function verifyDeveloperMfa(User $user, string $code, Request $request): array
    {
        if (! $user->isPlatformDeveloper()) {
            throw ValidationException::withMessages(['code' => ['Unauthorized account scope.']]);
        }

        if (! $this->mfa->verifyChallengeCode($user, $code, $request)) {
            $this->audit->recordLoginAttempt($user->email, 'developer', false, $user, 'invalid_mfa_code', $request);
            throw ValidationException::withMessages([
                'code' => ['Invalid authentication or recovery code.'],
            ]);
        }

        // Revoke the temporary challenge token
        $currentToken = $user->currentAccessToken();
        if ($currentToken) {
            ApiTokenSession::query()->where('token_id', $currentToken->id)->update(['revoked_at' => now()]);
            $currentToken->delete();
        }

        $expMinutes = (int) config('restaurant_os.security.developer_token_expiration_minutes', 480);
        $abilities = array_merge(['platform:access'], $user->platformPermissionNames());
        $token = $user->createToken('developer-session', $abilities, now()->addMinutes($expMinutes));

        ApiTokenSession::create([
            'token_id' => $token->accessToken->id,
            'user_id' => $user->id,
            'client_app' => ClientApp::WEB->value,
            'device_name' => 'developer-portal',
            'ip_address' => $request->ip(),
            'mfa_verified' => true,
            'last_active_at' => now(),
        ]);

        $this->audit->recordLoginAttempt($user->email, 'developer', true, $user, null, $request);
        $this->audit->recordAudit('developer.login_success', 'developer', $user, null, User::class, $user->id, null, null, $request);

        return [
            'status' => 'authenticated',
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'user' => $user->load('platformRoles.permissions'),
        ];
    }

    /**
     * Authenticates restaurant staff / owners for Web SPA or Flutter Android apps.
     */
    public function loginTenantUser(
        string $email,
        string $password,
        ClientApp $clientApp,
        Request $request,
        ?int $restaurantId = null,
        ?string $deviceName = null,
        ?string $appVersion = null,
    ): array {
        $context = match ($clientApp) {
            ClientApp::MANAGER_ANDROID => 'mobile_manager',
            ClientApp::KITCHEN_ANDROID => 'mobile_kitchen',
            ClientApp::WEB => 'restaurant',
        };

        $user = User::query()->where('email', mb_strtolower($email))->first();

        if (! $user || ! Hash::check($password, $user->password)) {
            $this->audit->recordLoginAttempt($email, $context, false, $user, 'invalid_credentials', $request);
            throw ValidationException::withMessages([
                'email' => [__('auth.failed')],
            ]);
        }

        if ($user->isPlatformDeveloper()) {
            $this->audit->recordLoginAttempt($email, $context, false, $user, 'developer_blocked_on_tenant_login', $request);
            $this->audit->recordSecurityEvent('invalid_login_scope', 'medium', $user, null, $request, [
                'attempted_context' => $context,
            ]);
            throw ValidationException::withMessages([
                'email' => ['Platform developer accounts must sign in via the Developer Portal.'],
            ]);
        }

        if ($this->audit->isAccountLocked($user)) {
            $this->audit->recordLoginAttempt($email, $context, false, $user, 'account_locked_or_suspended', $request);
            throw ValidationException::withMessages([
                'email' => ['Account is suspended or temporarily locked.'],
            ]);
        }

        $memberships = $user->memberships()
            ->with(['restaurant', 'role.permissions'])
            ->where('status', MembershipStatus::ACTIVE->value)
            ->get()
            ->filter(fn (RestaurantMembership $m) => $m->restaurant !== null && ! in_array($m->restaurant->status, [RestaurantStatus::REJECTED, RestaurantStatus::ARCHIVED], true));

        if ($memberships->isEmpty()) {
            $this->audit->recordLoginAttempt($email, $context, false, $user, 'no_active_restaurant_membership', $request);
            throw ValidationException::withMessages([
                'email' => ['No active restaurant workspace membership found for this account.'],
            ]);
        }

        $selectedMembership = $restaurantId
            ? $memberships->firstWhere('restaurant_id', $restaurantId)
            : $memberships->first();

        if (! $selectedMembership) {
            $this->audit->recordSecurityEvent('cross_tenant_blocked', 'high', $user, $restaurantId, $request, [
                'reason' => 'login_requested_unowned_restaurant',
            ]);
            throw ValidationException::withMessages([
                'restaurant_id' => ['You do not belong to the requested restaurant.'],
            ]);
        }

        // Enforce Android client app role separation
        if ($clientApp === ClientApp::KITCHEN_ANDROID && ! $selectedMembership->hasPermission('kitchen.view')) {
            $this->audit->recordLoginAttempt($email, $context, false, $user, 'missing_kitchen_permission', $request);
            throw ValidationException::withMessages([
                'email' => ['This account lacks Kitchen Display permissions.'],
            ]);
        }

        if ($clientApp === ClientApp::MANAGER_ANDROID && ! $selectedMembership->hasPermission('restaurant.dashboard.view')) {
            $this->audit->recordLoginAttempt($email, $context, false, $user, 'missing_manager_permission', $request);
            throw ValidationException::withMessages([
                'email' => ['This account lacks Restaurant Manager permissions.'],
            ]);
        }

        $expMinutes = $clientApp === ClientApp::WEB
            ? 720
            : (int) config('restaurant_os.security.mobile_token_expiration_minutes', 43200);

        $abilities = array_merge(
            ["app:{$clientApp->value}", "tenant:{$selectedMembership->restaurant_id}"],
            $selectedMembership->effectivePermissionNames()
        );

        $token = $user->createToken(
            $deviceName ?: "{$clientApp->value}-session",
            $abilities,
            now()->addMinutes($expMinutes)
        );

        ApiTokenSession::create([
            'token_id' => $token->accessToken->id,
            'user_id' => $user->id,
            'restaurant_id' => $selectedMembership->restaurant_id,
            'client_app' => $clientApp->value,
            'device_name' => $deviceName,
            'app_version' => $appVersion,
            'ip_address' => $request->ip(),
            'mfa_verified' => false,
            'last_active_at' => now(),
        ]);

        $this->audit->recordLoginAttempt($email, $context, true, $user, null, $request);
        $this->audit->recordAudit(
            'tenant_user.login_success',
            'restaurant_user',
            $user,
            $selectedMembership->restaurant_id,
            User::class,
            $user->id,
            null,
            ['client_app' => $clientApp->value],
            $request
        );

        return [
            'status' => 'authenticated',
            'token' => $token->plainTextToken,
            'expires_at' => $token->accessToken->expires_at?->toIso8601String(),
            'user' => $user,
            'active_restaurant' => $selectedMembership->restaurant,
            'active_role' => $selectedMembership->role?->name,
            'permissions' => $selectedMembership->effectivePermissionNames(),
            'memberships' => $memberships->values()->map(fn (RestaurantMembership $m) => [
                'restaurant_id' => $m->restaurant_id,
                'restaurant_slug' => $m->restaurant->slug,
                'restaurant_name' => $m->restaurant->name,
                'restaurant_status' => $m->restaurant->status->value,
                'role' => $m->role?->name,
            ]),
        ];
    }

    /**
     * Registers a new restaurant owner + restaurant tenant + settings + trial subscription atomically.
     *
     * @param  array<string, mixed>  $data
     */
    public function registerRestaurant(array $data, Request $request): array
    {
        return DB::transaction(function () use ($data, $request) {
            $owner = User::create([
                'uuid' => (string) Str::uuid(),
                'name' => $data['owner_name'],
                'email' => mb_strtolower($data['owner_email']),
                'phone' => $data['owner_phone'],
                'password' => $data['password'],
                'account_scope' => AccountScope::TENANT_MEMBER,
                'status' => UserStatus::ACTIVE,
                'locale' => $data['locale'] ?? 'en',
            ]);

            $baseSlug = Str::slug($data['restaurant_name']);
            $slug = $baseSlug ?: 'restaurant';
            $suffix = 1;
            while (Restaurant::withTrashed()->where('slug', $slug)->exists()) {
                $slug = $baseSlug.'-'.$suffix++;
            }

            $restaurant = Restaurant::create([
                'uuid' => (string) Str::uuid(),
                'slug' => $slug,
                'name' => $data['restaurant_name'],
                'translations' => [
                    'en' => ['name' => $data['restaurant_name'], 'description' => $data['description'] ?? ''],
                    'fr' => ['name' => $data['restaurant_name'], 'description' => $data['description'] ?? ''],
                    'ar' => ['name' => $data['restaurant_name'], 'description' => $data['description'] ?? ''],
                ],
                'email' => mb_strtolower($data['restaurant_email'] ?? $data['owner_email']),
                'phone' => $data['restaurant_phone'] ?? $data['owner_phone'],
                'address_line' => $data['address_line'] ?? null,
                'city' => $data['city'] ?? null,
                'country_code' => $data['country_code'] ?? 'DZ',
                'currency_code' => $data['currency_code'] ?? 'DZD',
                'currency_minor_unit' => 2,
                'default_locale' => $data['locale'] ?? 'en',
                'timezone' => $data['timezone'] ?? 'Africa/Algiers',
                'status' => RestaurantStatus::PENDING_APPROVAL,
            ]);

            RestaurantSetting::create([
                'restaurant_id' => $restaurant->id,
                'supported_locales' => ['ar', 'fr', 'en'],
                'future_modules' => config('restaurant_os.future_modules'),
            ]);

            $ownerRole = Role::query()->where('name', 'restaurant_owner')->firstOrFail();

            $membership = RestaurantMembership::create([
                'restaurant_id' => $restaurant->id,
                'user_id' => $owner->id,
                'role_id' => $ownerRole->id,
                'status' => MembershipStatus::ACTIVE,
                'joined_at' => now(),
            ]);

            $planCode = $data['plan_code'] ?? 'free_trial';
            $plan = Plan::query()->where('code', $planCode)->where('is_active', true)->first()
                ?? Plan::query()->where('code', 'free_trial')->firstOrFail();

            $subscription = Subscription::create([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restaurant->id,
                'plan_id' => $plan->id,
                'status' => SubscriptionStatus::PENDING,
                'billing_cycle' => $plan->code === 'free_trial' ? 'trial' : ($data['billing_cycle'] ?? 'monthly'),
                'activation_method' => $plan->code === 'free_trial' ? 'trial' : 'manual_developer',
                'price_minor' => ($data['billing_cycle'] ?? 'monthly') === 'yearly' ? $plan->price_yearly_minor : $plan->price_monthly_minor,
                'currency_code' => $plan->currency_code,
                'plan_snapshot' => [
                    'code' => $plan->code,
                    'max_menus' => $plan->max_menus,
                    'max_products' => $plan->max_products,
                    'max_staff' => $plan->max_staff,
                    'max_tables' => $plan->max_tables,
                ],
            ]);

            $token = $owner->createToken('web-onboarding', [
                'app:web',
                "tenant:{$restaurant->id}",
                ...$membership->load('role.permissions')->effectivePermissionNames(),
            ], now()->addHours(12));

            ApiTokenSession::create([
                'token_id' => $token->accessToken->id,
                'user_id' => $owner->id,
                'restaurant_id' => $restaurant->id,
                'client_app' => ClientApp::WEB->value,
                'device_name' => 'web-registration',
                'ip_address' => $request->ip(),
                'mfa_verified' => false,
                'last_active_at' => now(),
            ]);

            $this->audit->recordAudit(
                'restaurant.registered',
                'restaurant_user',
                $owner,
                $restaurant->id,
                Restaurant::class,
                $restaurant->id,
                null,
                ['slug' => $restaurant->slug, 'plan_code' => $plan->code],
                $request
            );

            return [
                'token' => $token->plainTextToken,
                'user' => $owner,
                'restaurant' => $restaurant,
                'subscription' => $subscription->load('plan'),
            ];
        });
    }

    public function logout(User $user, Request $request): void
    {
        $token = $user->currentAccessToken();
        if ($token) {
            ApiTokenSession::query()
                ->where('token_id', $token->id)
                ->update(['revoked_at' => now()]);
            $token->delete();
        }

        $this->audit->recordAudit(
            'auth.logout',
            $user->isPlatformDeveloper() ? 'developer' : 'restaurant_user',
            $user,
            null,
            User::class,
            $user->id,
            null,
            null,
            $request
        );
    }
}
