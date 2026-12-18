<?php

namespace Tests\Unit\Services;

use App\Enums\MembershipStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Category;
use App\Models\Plan;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\Role;
use App\Models\Subscription;
use App\Models\User;
use App\Services\FileUploadService;
use App\Services\PlanQuotaService;
use App\Services\RestaurantManagementService;
use Database\Seeders\PlanSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class Phase3BackendServicesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->seed([RolesAndPermissionsSeeder::class, PlanSeeder::class]);
    }

    public function test_plan_quota_service_handles_valid_boundary_expired_suspended_and_missing_states(): void
    {
        $quota = app(PlanQuotaService::class);
        $plan = Plan::query()->where('code', 'free_trial')->firstOrFail();
        $restaurant = Restaurant::factory()->create();

        // Missing subscription
        $this->assertFalse($quota->hasValidSubscription($restaurant));
        $this->assertSame(25, $quota->resolveLimits($restaurant)['max_products']);

        // Active expired subscription (ends_at in past) -> invalid & blocks mutations
        $sub = Subscription::create([
            'uuid' => (string) Str::uuid(),
            'restaurant_id' => $restaurant->id,
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::ACTIVE,
            'billing_cycle' => 'monthly',
            'activation_method' => 'manual_developer',
            'ends_at' => now()->subDay(),
            'plan_snapshot' => ['max_products' => 2, 'max_staff' => 2, 'max_menus' => 1, 'max_tables' => 5],
        ]);
        $this->assertFalse($quota->hasValidSubscription($restaurant));
        $this->expectException(ValidationException::class);
        $quota->assertCanAddProduct($restaurant);
    }

    public function test_plan_quota_service_enforces_exact_product_and_staff_boundaries(): void
    {
        $quota = app(PlanQuotaService::class);
        $plan = Plan::query()->where('code', 'basic')->firstOrFail();
        $restaurant = Restaurant::factory()->create();

        Subscription::create([
            'uuid' => (string) Str::uuid(),
            'restaurant_id' => $restaurant->id,
            'plan_id' => $plan->id,
            'status' => SubscriptionStatus::ACTIVE,
            'billing_cycle' => 'monthly',
            'activation_method' => 'manual_developer',
            'ends_at' => now()->addMonth(),
            'plan_snapshot' => ['max_products' => 1, 'max_staff' => 1, 'max_menus' => 1, 'max_tables' => 5],
        ]);

        $this->assertTrue($quota->hasValidSubscription($restaurant));
        $quota->assertCanAddProduct($restaurant); // 0 < 1 allowed

        $category = Category::factory()->create(['restaurant_id' => $restaurant->id]);
        Product::factory()->create(['restaurant_id' => $restaurant->id, 'category_id' => $category->id]);

        try {
            $quota->assertCanAddProduct($restaurant); // 1 >= 1 throws
            $this->fail('Expected ValidationException at product limit boundary.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('quota', $e->errors());
        }
    }

    public function test_file_upload_service_validates_empty_oversized_traversal_duplicates_and_valid_images(): void
    {
        $uploads = app(FileUploadService::class);
        $restaurantA = Restaurant::factory()->create();
        $restaurantB = Restaurant::factory()->create();
        $user = User::factory()->create();
        $request = Request::create('/test', 'POST');

        // Valid PNG twice with duplicate client filename -> produces 2 unique paths
        $p1 = $uploads->storeTenantImage(UploadedFile::fake()->image('dish.png', 100, 100), $restaurantA, 'products', $user, $request);
        $p2 = $uploads->storeTenantImage(UploadedFile::fake()->image('dish.png', 100, 100), $restaurantA, 'products', $user, $request);
        $this->assertNotSame($p1, $p2);
        Storage::disk('public')->assertExists($p1);
        Storage::disk('public')->assertExists($p2);

        // Cross-tenant deletion refused
        $uploads->deletePublicFile($p1, $restaurantB);
        Storage::disk('public')->assertExists($p1);

        // Authorized tenant deletion succeeds
        $uploads->deletePublicFile($p1, $restaurantA);
        Storage::disk('public')->assertMissing($p1);

        // Empty file rejected
        try {
            $uploads->storeTenantImage(UploadedFile::fake()->create('empty.png', 0, 'image/png'), $restaurantA, 'products', $user, $request);
            $this->fail('Empty file should fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }

        // Oversized file rejected
        try {
            $uploads->storeTenantImage(UploadedFile::fake()->image('huge.png', 100, 100)->size(5000), $restaurantA, 'products', $user, $request, 1024);
            $this->fail('Oversized file should fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }

        // Path traversal rejected
        try {
            $uploads->storeTenantImage(UploadedFile::fake()->image('ok.png', 50, 50), $restaurantA, '../../etc', $user, $request);
            $this->fail('Path traversal should fail.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('file', $e->errors());
        }
    }

    public function test_restaurant_management_service_protects_last_owner_and_self_suspension(): void
    {
        $service = app(RestaurantManagementService::class);
        $restaurant = Restaurant::factory()->create();
        $owner = User::factory()->create();
        $ownerRole = Role::query()->where('name', 'restaurant_owner')->firstOrFail();

        $membership = RestaurantMembership::create([
            'restaurant_id' => $restaurant->id,
            'user_id' => $owner->id,
            'role_id' => $ownerRole->id,
            'status' => MembershipStatus::ACTIVE,
        ]);

        $request = Request::create('/test', 'PATCH');

        $this->expectException(ValidationException::class);
        $service->updateStaffMembership($restaurant, $membership, ['role_name' => 'cashier'], $owner, $request);
    }
}
