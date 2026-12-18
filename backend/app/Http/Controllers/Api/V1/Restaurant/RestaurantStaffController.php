<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Enums\MembershipStatus;
use App\Enums\RoleScope;
use App\Http\Controllers\Controller;
use App\Models\RestaurantMembership;
use App\Models\Role;
use App\Services\RestaurantManagementService;
use App\Services\SecurityAuditService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class RestaurantStaffController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly RestaurantManagementService $service,
        private readonly SecurityAuditService $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', RestaurantMembership::class);
        $restaurant = $this->tenantContext->restaurant();
        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        $staff = RestaurantMembership::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['user:id,uuid,name,email,phone,status,locale,last_login_at', 'role:id,name,display_name'])
            ->orderBy('id')
            ->paginate($perPage);

        return response()->json($staff);
    }

    public function roles(): JsonResponse
    {
        Gate::authorize('viewAny', RestaurantMembership::class);

        $roles = Role::query()
            ->where('guard_scope', RoleScope::RESTAURANT->value)
            ->with('permissions:id,name,module')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $roles]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', RestaurantMembership::class);
        $restaurant = $this->tenantContext->restaurant();

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'email' => ['required', 'string', 'email:rfc', 'max:191'],
            'phone' => ['nullable', 'string', 'max:32'],
            'password' => ['required', 'string', Password::min(8)->letters()->numbers()],
            'role_name' => ['required', 'string'],
            'locale' => ['nullable', 'string', Rule::in(['ar', 'fr', 'en'])],
            'custom_permissions' => ['nullable', 'array'],
        ]);

        $membership = $this->service->inviteOrCreateStaff($restaurant, $validated, $request->user(), $request);

        return response()->json(['message' => 'Staff member added.', 'data' => $membership], 201);
    }

    public function update(RestaurantMembership $membership, Request $request): JsonResponse
    {
        $restaurant = $this->tenantContext->restaurant();
        if ((int) $membership->restaurant_id !== (int) $restaurant->id) {
            $this->audit->recordSecurityEvent('cross_tenant_blocked', 'high', $request->user(), $restaurant->id, $request, [
                'target_membership_id' => $membership->id,
            ]);

            return response()->json(['message' => 'Staff membership not found.'], 404);
        }

        Gate::authorize('update', $membership);

        $validated = $request->validate([
            'role_name' => ['sometimes', 'string'],
            'status' => ['sometimes', Rule::in(array_column(MembershipStatus::cases(), 'value'))],
            'custom_permissions' => ['nullable', 'array'],
        ]);

        $updated = $this->service->updateStaffMembership($restaurant, $membership, $validated, $request->user(), $request);

        return response()->json(['message' => 'Staff membership updated.', 'data' => $updated]);
    }

    public function destroy(RestaurantMembership $membership, Request $request): JsonResponse
    {
        $restaurant = $this->tenantContext->restaurant();
        if ((int) $membership->restaurant_id !== (int) $restaurant->id) {
            $this->audit->recordSecurityEvent('cross_tenant_blocked', 'high', $request->user(), $restaurant->id, $request, [
                'target_membership_id' => $membership->id,
            ]);

            return response()->json(['message' => 'Staff membership not found.'], 404);
        }

        Gate::authorize('delete', $membership);

        $updated = $this->service->updateStaffMembership(
            $restaurant,
            $membership,
            ['status' => MembershipStatus::SUSPENDED->value],
            $request->user(),
            $request
        );

        return response()->json(['message' => 'Staff member suspended.', 'data' => $updated]);
    }
}
