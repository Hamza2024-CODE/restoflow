<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\UserStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ContactInquiry;
use App\Models\LoginAttempt;
use App\Models\Plan;
use App\Models\PlatformSetting;
use App\Models\Restaurant;
use App\Models\SecurityEvent;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\DeveloperPortalService;
use App\Services\SecurityAuditService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class DeveloperPortalController extends Controller
{
    public function __construct(
        private readonly DeveloperPortalService $service,
        private readonly SecurityAuditService $audit,
    ) {}

    public function dashboard(): JsonResponse
    {
        return response()->json($this->service->dashboardSummary());
    }

    public function restaurants(Request $request): JsonResponse
    {
        $query = Restaurant::query()
            ->with(['activeSubscription.plan'])
            ->withCount(['memberships', 'menus', 'orders']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('slug', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('city', 'like', "%{$search}%");
            });
        }

        return response()->json($query->latest('id')->paginate(15));
    }

    public function showRestaurant(Restaurant $restaurant): JsonResponse
    {
        Gate::authorize('view', $restaurant);

        return response()->json([
            'data' => $restaurant->load([
                'settings',
                'memberships.user:id,name,email,phone,status',
                'memberships.role:id,name,display_name',
                'subscriptions.plan',
                'subscriptions.payments',
            ]),
        ]);
    }

    public function approveRestaurant(Restaurant $restaurant, Request $request): JsonResponse
    {
        Gate::authorize('approveOrSuspend', $restaurant);
        $updated = $this->service->approveRestaurant($restaurant, $request->user(), $request);

        return response()->json(['message' => 'Restaurant approved and activated.', 'data' => $updated]);
    }

    public function rejectRestaurant(Restaurant $restaurant, Request $request): JsonResponse
    {
        Gate::authorize('approveOrSuspend', $restaurant);
        $validated = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $updated = $this->service->rejectRestaurant($restaurant, $request->user(), $validated['reason'], $request);

        return response()->json(['message' => 'Restaurant application rejected.', 'data' => $updated]);
    }

    public function suspendRestaurant(Restaurant $restaurant, Request $request): JsonResponse
    {
        Gate::authorize('approveOrSuspend', $restaurant);
        $validated = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $updated = $this->service->suspendRestaurant($restaurant, $request->user(), $validated['reason'], $request);

        return response()->json(['message' => 'Restaurant suspended.', 'data' => $updated]);
    }

    public function reactivateRestaurant(Restaurant $restaurant, Request $request): JsonResponse
    {
        Gate::authorize('approveOrSuspend', $restaurant);
        $updated = $this->service->reactivateRestaurant($restaurant, $request->user(), $request);

        return response()->json(['message' => 'Restaurant reactivated.', 'data' => $updated]);
    }

    public function subscriptions(Request $request): JsonResponse
    {
        $query = Subscription::query()->with(['restaurant:id,name,slug,status', 'plan:id,code,name,currency_code']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json($query->latest('id')->paginate(20));
    }

    public function assignSubscription(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'restaurant_id' => ['required', 'exists:restaurants,id'],
            'plan_id' => ['required', 'exists:plans,id'],
            'billing_cycle' => ['required', Rule::in(['trial', 'monthly', 'yearly'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $restaurant = Restaurant::findOrFail($validated['restaurant_id']);
        $plan = Plan::findOrFail($validated['plan_id']);

        $subscription = $this->service->createSubscription(
            $restaurant,
            $plan,
            $validated['billing_cycle'],
            $request->user(),
            $validated['notes'] ?? null,
            $request
        );

        return response()->json(['message' => 'Subscription assigned.', 'data' => $subscription], 201);
    }

    public function updateSubscriptionStatus(Subscription $subscription, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['pending', 'approved', 'active', 'expired', 'suspended', 'cancelled'])],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        $old = $subscription->status?->value;
        $subscription->forceFill([
            'status' => $validated['status'],
            'notes' => $validated['notes'] ?? $subscription->notes,
            'cancelled_at' => $validated['status'] === 'cancelled' ? now() : $subscription->cancelled_at,
        ])->save();

        $this->audit->recordAudit(
            'subscription.status_updated',
            'developer',
            $request->user(),
            $subscription->restaurant_id,
            Subscription::class,
            $subscription->id,
            ['status' => $old],
            ['status' => $validated['status']],
            $request
        );

        return response()->json(['message' => 'Subscription updated.', 'data' => $subscription->fresh(['restaurant', 'plan'])]);
    }

    public function plans(): JsonResponse
    {
        return response()->json([
            'data' => Plan::query()->orderBy('sort_order')->get(),
        ]);
    }

    public function updatePlan(Plan $plan, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'price_monthly_minor' => ['sometimes', 'integer', 'min:0'],
            'price_yearly_minor' => ['sometimes', 'integer', 'min:0'],
            'trial_days' => ['sometimes', 'integer', 'min:0', 'max:90'],
            'max_menus' => ['sometimes', 'integer', 'min:1'],
            'max_products' => ['sometimes', 'integer', 'min:1'],
            'max_staff' => ['sometimes', 'integer', 'min:1'],
            'max_tables' => ['sometimes', 'integer', 'min:1'],
            'is_active' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
            'features' => ['sometimes', 'array'],
        ]);

        $old = $plan->only(array_keys($validated));
        $plan->update($validated);

        $this->audit->recordAudit(
            'plan.updated',
            'developer',
            $request->user(),
            null,
            Plan::class,
            $plan->id,
            $old,
            $validated,
            $request
        );

        return response()->json(['message' => 'Plan updated.', 'data' => $plan->fresh()]);
    }

    public function payments(Request $request): JsonResponse
    {
        $query = SubscriptionPayment::query()
            ->with(['restaurant:id,name,slug,status', 'subscription.plan:id,code,name']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json($query->latest('id')->paginate(20));
    }

    public function verifyPayment(SubscriptionPayment $subscriptionPayment, Request $request): JsonResponse
    {
        $validated = $request->validate(['notes' => ['nullable', 'string', 'max:500']]);

        try {
            $updated = $this->service->verifySubscriptionPayment(
                $subscriptionPayment,
                $request->user(),
                $validated['notes'] ?? null,
                $request
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'Payment verified and subscription activated.', 'data' => $updated]);
    }

    public function rejectPayment(SubscriptionPayment $subscriptionPayment, Request $request): JsonResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);
        $updated = $this->service->rejectSubscriptionPayment($subscriptionPayment, $request->user(), $validated['reason'], $request);

        return response()->json(['message' => 'Subscription payment rejected.', 'data' => $updated]);
    }

    public function users(Request $request): JsonResponse
    {
        $query = User::query()
            ->with(['platformRoles:id,name', 'memberships.restaurant:id,name,slug', 'memberships.role:id,name']);

        if ($scope = $request->query('account_scope')) {
            $query->where('account_scope', $scope);
        }

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%");
            });
        }

        return response()->json($query->latest('id')->paginate(20));
    }

    public function updateUserStatus(User $user, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(array_column(UserStatus::cases(), 'value'))],
        ]);

        try {
            $updated = $this->service->updateUserStatus(
                $user,
                UserStatus::from($validated['status']),
                $request->user(),
                $request
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['message' => 'User account status updated.', 'data' => $updated]);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $query = AuditLog::query()->with(['actor:id,name,email', 'restaurant:id,name,slug']);

        if ($action = $request->query('action')) {
            $query->where('action', 'like', "%{$action}%");
        }

        return response()->json($query->latest('id')->paginate(25));
    }

    public function securityEvents(Request $request): JsonResponse
    {
        $query = SecurityEvent::query()->with(['user:id,name,email']);

        if ($severity = $request->query('severity')) {
            $query->where('severity', $severity);
        }

        return response()->json($query->latest('id')->paginate(25));
    }

    public function loginAttempts(Request $request): JsonResponse
    {
        return response()->json(
            LoginAttempt::query()->with('user:id,name,email')->latest('id')->paginate(25)
        );
    }

    public function supportTickets(Request $request): JsonResponse
    {
        $query = SupportTicket::query()
            ->with(['restaurant:id,name,slug', 'author:id,name,email', 'messages.sender:id,name,email,account_scope']);

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json($query->latest('id')->paginate(15));
    }

    public function replySupportTicket(SupportTicket $supportTicket, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'body' => ['required', 'string', 'min:2', 'max:3000'],
            'is_internal_note' => ['sometimes', 'boolean'],
        ]);

        $message = $this->service->replyToTicket(
            $supportTicket,
            $request->user(),
            $validated['body'],
            (bool) ($validated['is_internal_note'] ?? false),
            $request
        );

        return response()->json(['message' => 'Reply sent.', 'data' => $message], 201);
    }

    public function updateSupportTicketStatus(SupportTicket $supportTicket, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['open', 'in_progress', 'waiting_restaurant', 'resolved', 'closed'])],
        ]);

        $supportTicket->forceFill(['status' => $validated['status']])->save();

        return response()->json(['message' => 'Ticket status updated.', 'data' => $supportTicket->fresh()]);
    }

    public function contactInquiries(Request $request): JsonResponse
    {
        $query = ContactInquiry::query();
        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json($query->latest('id')->paginate(15));
    }

    public function updateContactInquiry(ContactInquiry $contactInquiry, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['new', 'in_review', 'resolved', 'archived'])],
            'admin_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $contactInquiry->forceFill([
            'status' => $validated['status'],
            'admin_notes' => $validated['admin_notes'] ?? $contactInquiry->admin_notes,
            'handled_by' => $request->user()->id,
            'handled_at' => now(),
        ])->save();

        return response()->json(['message' => 'Contact inquiry updated.', 'data' => $contactInquiry->fresh()]);
    }

    public function settings(): JsonResponse
    {
        return response()->json([
            'data' => PlatformSetting::query()->orderBy('group')->orderBy('key')->get(),
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'key' => ['required', 'string', 'max:120'],
            'group' => ['required', 'string', 'max:64'],
            'value' => ['required', 'array'],
        ]);

        $setting = $this->service->updatePlatformSetting(
            $validated['key'],
            $validated['group'],
            $validated['value'],
            $request->user(),
            $request
        );

        return response()->json(['message' => 'Platform setting saved.', 'data' => $setting]);
    }
}
