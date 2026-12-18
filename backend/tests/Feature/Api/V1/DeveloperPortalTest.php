<?php

namespace Tests\Feature\Api\V1;

use App\Enums\RestaurantStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\UserStatus;
use App\Models\Plan;
use App\Models\Restaurant;
use App\Models\Role;
use App\Models\SubscriptionPayment;
use App\Models\SupportTicket;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DeveloperPortalTest extends TestCase
{
    use RefreshDatabase;

    private User $developer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DatabaseSeeder::class);
        $this->developer = User::query()->where('email', 'developer@restaurantos.local')->firstOrFail();
    }

    public function test_developer_can_view_dashboard_and_approve_reject_suspend_reactivate_restaurants(): void
    {
        Sanctum::actingAs($this->developer, ['platform:access']);

        $this->getJson('/api/v1/developer/dashboard')
            ->assertOk()
            ->assertJsonStructure(['kpis' => ['total_restaurants', 'pending_approvals', 'pending_payments', 'estimated_mrr_minor']]);

        $pendingRestaurant = Restaurant::query()->where('slug', 'atlas-coffee-roasters')->firstOrFail();

        // Approve
        $this->postJson("/api/v1/developer/restaurants/{$pendingRestaurant->id}/approve")
            ->assertOk()
            ->assertJsonPath('data.status', RestaurantStatus::ACTIVE->value);

        // Suspend
        $this->postJson("/api/v1/developer/restaurants/{$pendingRestaurant->id}/suspend", [
            'reason' => 'Billing compliance verification required.',
        ])->assertOk()
            ->assertJsonPath('data.status', RestaurantStatus::SUSPENDED->value);

        // Reactivate
        $this->postJson("/api/v1/developer/restaurants/{$pendingRestaurant->id}/reactivate")
            ->assertOk()
            ->assertJsonPath('data.status', RestaurantStatus::ACTIVE->value);

        // Reject another pending restaurant
        $pending2 = Restaurant::factory()->pending()->create(['slug' => 'sahara-tea']);
        $this->postJson("/api/v1/developer/restaurants/{$pending2->id}/reject", [
            'reason' => 'Duplicate registration submission.',
        ])->assertOk()
            ->assertJsonPath('data.status', RestaurantStatus::REJECTED->value);

        $this->assertDatabaseHas('audit_logs', ['action' => 'restaurant.approved', 'restaurant_id' => $pendingRestaurant->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'restaurant.suspended', 'restaurant_id' => $pendingRestaurant->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'restaurant.rejected', 'restaurant_id' => $pending2->id]);
    }

    public function test_verifying_subscription_payment_activates_subscription_and_restaurant_atomically(): void
    {
        Sanctum::actingAs($this->developer, ['platform:access']);

        $payment = SubscriptionPayment::query()->where('reference_number', 'CCP-2026-884192')->firstOrFail();

        $this->postJson("/api/v1/developer/payments/{$payment->id}/verify", [
            'notes' => 'CCP receipt matched bank statement.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'verified');

        $this->assertDatabaseHas('subscriptions', [
            'id' => $payment->subscription_id,
            'status' => SubscriptionStatus::ACTIVE->value,
        ]);

        $this->assertDatabaseHas('restaurants', [
            'id' => $payment->restaurant_id,
            'status' => RestaurantStatus::ACTIVE->value,
        ]);

        // Duplicate verification rejected
        $this->postJson("/api/v1/developer/payments/{$payment->id}/verify")
            ->assertUnprocessable();
    }

    public function test_developer_can_manage_plans_users_support_and_settings(): void
    {
        Sanctum::actingAs($this->developer, ['platform:access']);

        $basicPlan = Plan::query()->where('code', 'basic')->firstOrFail();
        $this->patchJson("/api/v1/developer/plans/{$basicPlan->id}", [
            'max_products' => 150,
        ])->assertOk()
            ->assertJsonPath('data.max_products', 150);

        $tenantUser = User::query()->where('email', 'owner@elyasmine.local')->firstOrFail();
        $this->patchJson("/api/v1/developer/users/{$tenantUser->id}/status", [
            'status' => UserStatus::SUSPENDED->value,
        ])->assertOk()
            ->assertJsonPath('data.status', UserStatus::SUSPENDED->value);

        // Developer cannot suspend own account
        $this->patchJson("/api/v1/developer/users/{$this->developer->id}/status", [
            'status' => UserStatus::SUSPENDED->value,
        ])->assertUnprocessable();

        // Reply & resolve support ticket
        $ticket = SupportTicket::query()->firstOrFail();
        $this->postJson("/api/v1/developer/support/tickets/{$ticket->id}/reply", [
            'body' => 'Custom domain support is queued for activation.',
        ])->assertCreated();

        $this->patchJson("/api/v1/developer/support/tickets/{$ticket->id}/status", [
            'status' => 'resolved',
        ])->assertOk()
            ->assertJsonPath('data.status', 'resolved');

        // Update platform settings
        $this->patchJson('/api/v1/developer/settings', [
            'key' => 'platform.onboarding',
            'group' => 'onboarding',
            'value' => ['require_developer_approval' => true, 'default_trial_plan_code' => 'free_trial', 'allow_self_registration' => true],
        ])->assertOk();
    }

    public function test_platform_support_role_cannot_verify_payments_or_approve_restaurants(): void
    {
        $supportDev = User::factory()->developer()->create([
            'mfa_enabled' => true,
            'mfa_secret' => 'JBSWY3DPEHPK3PXP',
        ]);
        $supportRole = Role::query()->where('name', 'platform_support')->firstOrFail();
        $supportDev->platformRoles()->attach($supportRole->id);

        Sanctum::actingAs($supportDev, ['platform:access']);

        $pending = Restaurant::query()->where('slug', 'atlas-coffee-roasters')->firstOrFail();
        $payment = SubscriptionPayment::query()->firstOrFail();

        // Support CAN view dashboard & support tickets
        $this->getJson('/api/v1/developer/dashboard')->assertOk();
        $this->getJson('/api/v1/developer/support/tickets')->assertOk();

        // Support CANNOT approve restaurants or verify payments
        $this->postJson("/api/v1/developer/restaurants/{$pending->id}/approve")->assertForbidden();
        $this->postJson("/api/v1/developer/payments/{$payment->id}/verify")->assertForbidden();
    }
}
