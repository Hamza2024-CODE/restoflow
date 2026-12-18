<?php

namespace App\Http\Middleware;

use App\Enums\MembershipStatus;
use App\Enums\RestaurantStatus;
use App\Models\ApiTokenSession;
use App\Models\Restaurant;
use App\Services\SecurityAuditService;
use App\Support\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Laravel\Sanctum\TransientToken;
use Symfony\Component\HttpFoundation\Response;

class ResolveTenantContext
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly SecurityAuditService $audit,
    ) {}

    public function handle(Request $request, Closure $next, string $mode = 'any'): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }

        if ($user->isPlatformDeveloper()) {
            $this->audit->recordSecurityEvent('privilege_escalation_attempt', 'medium', $user, null, $request, [
                'reason' => 'developer_accessed_tenant_endpoint',
            ]);

            return response()->json(['message' => 'Platform developer accounts cannot operate as tenant members.'], 403);
        }

        if (! $user->isActive()) {
            return response()->json(['message' => 'Account is suspended or locked.'], 403);
        }

        $requestedHeader = $request->header('X-Restaurant-Id');
        $routeRestaurant = $request->route('restaurant');

        $restaurantId = null;
        if ($routeRestaurant instanceof Restaurant) {
            $restaurantId = $routeRestaurant->id;
        } elseif (is_numeric($routeRestaurant)) {
            $restaurantId = (int) $routeRestaurant;
        } elseif (is_numeric($requestedHeader)) {
            $restaurantId = (int) $requestedHeader;
        }

        if ($restaurantId === null) {
            $memberships = $user->memberships()
                ->where('status', MembershipStatus::ACTIVE->value)
                ->get();

            if ($memberships->count() === 1) {
                $restaurantId = (int) $memberships->first()->restaurant_id;
            } elseif ($memberships->count() > 1) {
                return response()->json([
                    'message' => 'Multiple restaurant memberships exist. Specify X-Restaurant-Id header.',
                    'code' => 'TENANT_CONTEXT_REQUIRED',
                ], 422);
            } else {
                return response()->json([
                    'message' => 'No active restaurant membership found.',
                    'code' => 'NO_RESTAURANT_MEMBERSHIP',
                ], 403);
            }
        }

        $token = $user->currentAccessToken();
        if ($token !== null && ! ($token instanceof TransientToken)) {
            $revoked = ApiTokenSession::query()
                ->where('token_id', $token->id)
                ->whereNotNull('revoked_at')
                ->exists();

            if ($revoked) {
                return response()->json(['message' => 'Token has been revoked.'], 401);
            }

            // Enforce token-level tenant pin if the token carries a tenant:<id> ability
            $abilities = $token->abilities ?? [];
            $pinnedTenants = array_values(array_filter($abilities, fn (string $ab) => str_starts_with($ab, 'tenant:')));
            if ($pinnedTenants !== [] && ! in_array("tenant:{$restaurantId}", $pinnedTenants, true)) {
                $this->audit->recordSecurityEvent('cross_tenant_blocked', 'high', $user, $restaurantId, $request, [
                    'reason' => 'token_pinned_to_different_tenant',
                    'pinned' => $pinnedTenants,
                ]);

                return response()->json(['message' => 'Token is not authorized for the requested restaurant.'], 403);
            }
        }

        $restaurant = Restaurant::query()->find($restaurantId);
        if (! $restaurant) {
            return response()->json(['message' => 'Restaurant not found.'], 404);
        }

        $membership = $user->activeMembershipFor($restaurant);
        if (! $membership) {
            $this->audit->recordSecurityEvent('cross_tenant_blocked', 'high', $user, $restaurant->id, $request, [
                'reason' => 'user_not_member_of_restaurant',
            ]);

            return response()->json(['message' => 'Forbidden: You do not belong to this restaurant.'], 403);
        }

        if (in_array($restaurant->status, [RestaurantStatus::REJECTED, RestaurantStatus::ARCHIVED], true)) {
            return response()->json(['message' => 'Restaurant account is closed or rejected.'], 403);
        }

        if ($mode === 'operational' && ! $restaurant->isOperational()) {
            return response()->json([
                'message' => 'Restaurant is not currently active for operations.',
                'restaurant_status' => $restaurant->status->value,
            ], 403);
        }

        $this->tenantContext->set($restaurant, $membership, true);

        try {
            return $next($request);
        } finally {
            $this->tenantContext->clear();
        }
    }
}
