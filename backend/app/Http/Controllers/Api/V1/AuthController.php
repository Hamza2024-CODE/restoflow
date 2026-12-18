<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\ClientApp;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\Auth\RegisterRestaurantRequest;
use App\Http\Requests\Api\V1\Auth\TenantLoginRequest;
use App\Http\Resources\Api\V1\RestaurantResource;
use App\Http\Resources\Api\V1\UserResource;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $auth,
    ) {}

    public function registerRestaurant(RegisterRestaurantRequest $request): JsonResponse
    {
        $result = $this->auth->registerRestaurant($request->validated(), $request);

        return response()->json([
            'message' => 'Restaurant registration submitted successfully.',
            'token' => $result['token'],
            'user' => new UserResource($result['user']),
            'restaurant' => new RestaurantResource($result['restaurant']),
            'subscription' => [
                'uuid' => $result['subscription']->uuid,
                'status' => $result['subscription']->status->value,
                'plan_code' => $result['subscription']->plan?->code,
            ],
        ], 201);
    }

    public function login(TenantLoginRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $clientApp = ClientApp::from($validated['client_app'] ?? ClientApp::WEB->value);

        $result = $this->auth->loginTenantUser(
            $validated['email'],
            $validated['password'],
            $clientApp,
            $request,
            isset($validated['restaurant_id']) ? (int) $validated['restaurant_id'] : null,
            $validated['device_name'] ?? null,
            $validated['app_version'] ?? null,
        );

        return response()->json([
            'status' => $result['status'],
            'token' => $result['token'],
            'expires_at' => $result['expires_at'],
            'user' => new UserResource($result['user']),
            'active_restaurant' => new RestaurantResource($result['active_restaurant']),
            'active_role' => $result['active_role'],
            'permissions' => $result['permissions'],
            'memberships' => $result['memberships'],
        ]);
    }

    public function me(Request $request): JsonResponse
    {
        $user = $request->user();
        $memberships = $user->memberships()
            ->with(['restaurant', 'role'])
            ->where('status', 'active')
            ->get()
            ->map(fn ($m) => [
                'restaurant_id' => $m->restaurant_id,
                'restaurant_slug' => $m->restaurant?->slug,
                'restaurant_name' => $m->restaurant?->name,
                'restaurant_status' => $m->restaurant?->status?->value,
                'role' => $m->role?->name,
            ]);

        return response()->json([
            'user' => new UserResource($user),
            'memberships' => $memberships,
        ]);
    }

    public function logout(Request $request): JsonResponse
    {
        $this->auth->logout($request->user(), $request);

        return response()->json(['message' => 'Logged out successfully.']);
    }
}
