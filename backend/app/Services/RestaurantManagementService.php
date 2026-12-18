<?php

namespace App\Services;

use App\Enums\AccountScope;
use App\Enums\MembershipStatus;
use App\Enums\RoleScope;
use App\Enums\UserStatus;
use App\Models\Category;
use App\Models\Discount;
use App\Models\KitchenStation;
use App\Models\Order;
use App\Models\Product;
use App\Models\ProductExtra;
use App\Models\ProductImage;
use App\Models\ProductVariation;
use App\Models\Restaurant;
use App\Models\RestaurantMembership;
use App\Models\RestaurantSetting;
use App\Models\Role;
use App\Models\SubscriptionPayment;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\User;
use App\Support\CurrencyFormatter;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RestaurantManagementService
{
    public function __construct(
        private readonly SecurityAuditService $audit,
        private readonly PlanQuotaService $quotas,
        private readonly FileUploadService $uploads,
    ) {}

    public function dashboard(Restaurant $restaurant): array
    {
        $limits = $this->quotas->resolveLimits($restaurant);
        $usage = $this->quotas->currentUsage($restaurant);

        $availableProducts = Product::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->whereNull('deleted_at')
            ->where('is_available', true)
            ->count();

        $activeDiscounts = Discount::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->whereNull('deleted_at')
            ->where('is_active', true)
            ->count();

        $ordersToday = Order::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->whereNull('deleted_at')
            ->whereDate('created_at', today())
            ->count();

        $revenueTodayMinor = (int) Order::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->whereNull('deleted_at')
            ->whereDate('created_at', today())
            ->whereNotIn('status', ['cancelled', 'rejected'])
            ->sum('total_minor');

        $sub = $restaurant->activeSubscription()->with('plan')->first()
            ?? $restaurant->subscriptions()->with('plan')->latest('id')->first();

        return [
            'kpis' => [
                'menus' => $usage['menus'],
                'categories' => $usage['categories'],
                'products' => $usage['products'],
                'available_products' => $availableProducts,
                'staff' => $usage['staff'],
                'tables' => $usage['tables'],
                'active_discounts' => $activeDiscounts,
                'orders_today' => $ordersToday,
                'revenue_today_minor' => $revenueTodayMinor,
                'revenue_today_formatted' => CurrencyFormatter::formatMinor($revenueTodayMinor, $restaurant->currency_code, $restaurant->currency_minor_unit, app()->getLocale()),
            ],
            'quotas' => [
                'limits' => $limits,
                'usage' => $usage,
            ],
            'subscription' => $sub ? [
                'uuid' => $sub->uuid,
                'status' => $sub->status?->value,
                'billing_cycle' => $sub->billing_cycle,
                'ends_at' => $sub->ends_at?->toIso8601String(),
                'plan' => $sub->plan?->only(['id', 'code', 'name']),
            ] : null,
        ];
    }

    public function updateProfile(Restaurant $restaurant, array $data, User $actor, Request $request): Restaurant
    {
        $old = $restaurant->only(array_keys($data));
        $restaurant->update($data);

        $this->audit->recordAudit(
            'restaurant.profile_updated',
            'restaurant_user',
            $actor,
            $restaurant->id,
            Restaurant::class,
            $restaurant->id,
            $old,
            $data,
            $request
        );

        return $restaurant->fresh(['settings']);
    }

    public function uploadBrandingMedia(Restaurant $restaurant, UploadedFile $file, string $type, User $actor, Request $request): Restaurant
    {
        $path = $this->uploads->storeTenantImage($file, $restaurant, 'branding', $actor, $request, 4096);
        $column = $type === 'cover' ? 'cover_path' : 'logo_path';

        $oldPath = $restaurant->{$column};
        $restaurant->forceFill([$column => $path])->save();
        $this->uploads->deletePublicFile($oldPath, $restaurant);

        $this->audit->recordAudit(
            "restaurant.{$type}_updated",
            'restaurant_user',
            $actor,
            $restaurant->id,
            Restaurant::class,
            $restaurant->id,
            [$column => $oldPath],
            [$column => $path],
            $request
        );

        return $restaurant->fresh();
    }

    public function updateSettings(Restaurant $restaurant, array $data, User $actor, Request $request): RestaurantSetting
    {
        $settings = $restaurant->settings()->firstOrCreate(['restaurant_id' => $restaurant->id]);
        $old = $settings->only(array_keys($data));
        $settings->update($data);

        $this->audit->recordAudit(
            'restaurant.settings_updated',
            'restaurant_user',
            $actor,
            $restaurant->id,
            RestaurantSetting::class,
            $settings->id,
            $old,
            $data,
            $request
        );

        return $settings->fresh();
    }

    public function inviteOrCreateStaff(Restaurant $restaurant, array $data, User $actor, Request $request): RestaurantMembership
    {
        $this->quotas->assertCanAddStaff($restaurant);

        $role = Role::query()
            ->where('name', $data['role_name'])
            ->where('guard_scope', RoleScope::RESTAURANT->value)
            ->first();

        if (! $role) {
            throw ValidationException::withMessages(['role_name' => ['Invalid restaurant role specified.']]);
        }

        if ($role->name === 'restaurant_owner') {
            $actorMembership = $actor->activeMembershipFor($restaurant);
            if ($actorMembership?->role?->name !== 'restaurant_owner') {
                throw ValidationException::withMessages(['role_name' => ['Only a restaurant owner may assign the owner role.']]);
            }
        }

        return DB::transaction(function () use ($restaurant, $data, $role, $actor, $request) {
            $email = mb_strtolower($data['email']);
            $user = User::query()->where('email', $email)->first();

            if ($user && $user->isPlatformDeveloper()) {
                throw ValidationException::withMessages(['email' => ['Platform developer accounts cannot be added as restaurant staff.']]);
            }

            if (! $user) {
                $user = User::create([
                    'uuid' => (string) Str::uuid(),
                    'name' => $data['name'],
                    'email' => $email,
                    'phone' => $data['phone'] ?? null,
                    'password' => $data['password'],
                    'account_scope' => AccountScope::TENANT_MEMBER,
                    'status' => UserStatus::ACTIVE,
                    'locale' => $data['locale'] ?? $restaurant->default_locale ?? 'en',
                ]);
            }

            $existing = RestaurantMembership::query()
                ->where('restaurant_id', $restaurant->id)
                ->where('user_id', $user->id)
                ->first();

            if ($existing) {
                throw ValidationException::withMessages(['email' => ['User already belongs to this restaurant.']]);
            }

            $membership = RestaurantMembership::create([
                'restaurant_id' => $restaurant->id,
                'user_id' => $user->id,
                'role_id' => $role->id,
                'status' => MembershipStatus::ACTIVE,
                'invited_by' => $actor->id,
                'joined_at' => now(),
                'custom_permissions' => $data['custom_permissions'] ?? null,
            ]);

            $this->audit->recordAudit(
                'restaurant.staff_added',
                'restaurant_user',
                $actor,
                $restaurant->id,
                RestaurantMembership::class,
                $membership->id,
                null,
                ['user_id' => $user->id, 'role' => $role->name],
                $request
            );

            return $membership->load(['user:id,uuid,name,email,phone,status,locale', 'role:id,name,display_name']);
        });
    }

    public function updateStaffMembership(Restaurant $restaurant, RestaurantMembership $membership, array $data, User $actor, Request $request): RestaurantMembership
    {
        if ($membership->user_id === $actor->id && isset($data['status']) && $data['status'] !== MembershipStatus::ACTIVE->value) {
            throw ValidationException::withMessages(['status' => ['You cannot suspend your own active membership.']]);
        }

        $isCurrentlyOwner = $membership->role?->name === 'restaurant_owner';
        if ($isCurrentlyOwner && (isset($data['status']) && $data['status'] !== MembershipStatus::ACTIVE->value || (isset($data['role_name']) && $data['role_name'] !== 'restaurant_owner'))) {
            $activeOwnersCount = RestaurantMembership::query()
                ->where('restaurant_id', $restaurant->id)
                ->where('status', MembershipStatus::ACTIVE->value)
                ->whereHas('role', fn ($q) => $q->where('name', 'restaurant_owner'))
                ->count();

            if ($activeOwnersCount <= 1) {
                throw ValidationException::withMessages(['role_name' => ['A restaurant must retain at least one active owner.']]);
            }
        }

        $updates = [];
        if (isset($data['role_name'])) {
            $role = Role::query()
                ->where('name', $data['role_name'])
                ->where('guard_scope', RoleScope::RESTAURANT->value)
                ->first();
            if (! $role) {
                throw ValidationException::withMessages(['role_name' => ['Invalid restaurant role specified.']]);
            }
            $updates['role_id'] = $role->id;
        }

        if (isset($data['status'])) {
            $updates['status'] = $data['status'];
        }

        if (array_key_exists('custom_permissions', $data)) {
            $updates['custom_permissions'] = $data['custom_permissions'];
        }

        $old = $membership->only(['role_id', 'status', 'custom_permissions']);
        $membership->update($updates);

        if (isset($updates['status']) && $updates['status'] !== MembershipStatus::ACTIVE->value) {
            // Revoke tokens issued for this tenant for the suspended staff member
            $membership->user?->tokens()->where('abilities', 'like', "%tenant:{$restaurant->id}%")->delete();
        }

        $this->audit->recordAudit(
            'restaurant.staff_updated',
            'restaurant_user',
            $actor,
            $restaurant->id,
            RestaurantMembership::class,
            $membership->id,
            $old,
            $updates,
            $request
        );

        return $membership->fresh(['user:id,uuid,name,email,phone,status,locale', 'role:id,name,display_name']);
    }

    public function createProduct(Restaurant $restaurant, array $data, User $actor, Request $request): Product
    {
        $this->quotas->assertCanAddProduct($restaurant);

        // Verify category ownership strictly inside this tenant
        $category = Category::query()
            ->where('restaurant_id', $restaurant->id)
            ->find($data['category_id']);

        if (! $category) {
            throw ValidationException::withMessages(['category_id' => ['Category does not belong to this restaurant.']]);
        }

        if (! empty($data['kitchen_station_id'])) {
            $stationOwned = KitchenStation::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->where('id', $data['kitchen_station_id'])
                ->exists();
            if (! $stationOwned) {
                throw ValidationException::withMessages(['kitchen_station_id' => ['Kitchen station does not belong to this restaurant.']]);
            }
        }

        $product = Product::create([
            'restaurant_id' => $restaurant->id,
            ...$data,
        ]);

        $this->audit->recordAudit(
            'product.created',
            'restaurant_user',
            $actor,
            $restaurant->id,
            Product::class,
            $product->id,
            null,
            ['sku' => $product->sku, 'base_price_minor' => $product->base_price_minor],
            $request
        );

        return $product->load(['category', 'images', 'variations', 'extras']);
    }

    public function uploadProductImage(Restaurant $restaurant, Product $product, UploadedFile $file, bool $isPrimary, User $actor, Request $request): ProductImage
    {
        $path = $this->uploads->storeTenantImage($file, $restaurant, 'products', $actor, $request, 3072);

        return DB::transaction(function () use ($restaurant, $product, $path, $isPrimary) {
            if ($isPrimary) {
                ProductImage::query()->where('product_id', $product->id)->update(['is_primary' => false]);
            }

            return ProductImage::create([
                'restaurant_id' => $restaurant->id,
                'product_id' => $product->id,
                'disk' => 'public',
                'path' => $path,
                'is_primary' => $isPrimary || ! $product->images()->exists(),
                'sort_order' => (int) ($product->images()->max('sort_order') ?? 0) + 1,
            ]);
        });
    }

    public function addProductVariation(Restaurant $restaurant, Product $product, array $data): ProductVariation
    {
        return ProductVariation::create([
            'restaurant_id' => $restaurant->id,
            'product_id' => $product->id,
            ...$data,
        ]);
    }

    public function addProductExtra(Restaurant $restaurant, Product $product, array $data): ProductExtra
    {
        return ProductExtra::create([
            'restaurant_id' => $restaurant->id,
            'product_id' => $product->id,
            ...$data,
        ]);
    }

    public function submitSubscriptionPayment(Restaurant $restaurant, array $data, User $actor, Request $request): SubscriptionPayment
    {
        $subscription = $restaurant->subscriptions()->where('id', $data['subscription_id'])->first();
        if (! $subscription) {
            throw ValidationException::withMessages(['subscription_id' => ['Subscription does not belong to this restaurant.']]);
        }

        $payment = SubscriptionPayment::create([
            'uuid' => (string) Str::uuid(),
            'subscription_id' => $subscription->id,
            'restaurant_id' => $restaurant->id,
            'amount_minor' => $data['amount_minor'],
            'currency_code' => $subscription->currency_code,
            'payment_method' => $data['payment_method'],
            'status' => 'submitted',
            'reference_number' => $data['reference_number'],
            'submitted_at' => now(),
            'metadata' => array_filter(['notes' => $data['notes'] ?? null]),
        ]);

        $this->audit->recordAudit(
            'subscription_payment.submitted',
            'restaurant_user',
            $actor,
            $restaurant->id,
            SubscriptionPayment::class,
            $payment->id,
            null,
            ['reference_number' => $payment->reference_number, 'amount_minor' => $payment->amount_minor],
            $request
        );

        return $payment;
    }

    public function createSupportTicket(Restaurant $restaurant, array $data, User $actor, Request $request): SupportTicket
    {
        return DB::transaction(function () use ($restaurant, $data, $actor, $request) {
            $ticket = SupportTicket::create([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restaurant->id,
                'user_id' => $actor->id,
                'ticket_number' => 'TKT-'.now()->format('Ymd').'-'.strtoupper(Str::random(4)),
                'subject' => $data['subject'],
                'category' => $data['category'] ?? 'technical',
                'priority' => $data['priority'] ?? 'medium',
                'status' => 'open',
                'last_reply_at' => now(),
            ]);

            SupportTicketMessage::create([
                'ticket_id' => $ticket->id,
                'sender_id' => $actor->id,
                'body' => $data['message'],
                'is_internal_note' => false,
            ]);

            $this->audit->recordAudit(
                'support_ticket.created',
                'restaurant_user',
                $actor,
                $restaurant->id,
                SupportTicket::class,
                $ticket->id,
                null,
                ['ticket_number' => $ticket->ticket_number],
                $request
            );

            return $ticket->load('messages.sender:id,name,email,account_scope');
        });
    }
}
