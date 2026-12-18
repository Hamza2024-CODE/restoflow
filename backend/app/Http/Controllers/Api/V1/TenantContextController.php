<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\MenuResource;
use App\Http\Resources\Api\V1\RestaurantResource;
use App\Models\Menu;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class TenantContextController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
    ) {}

    public function context(Request $request): JsonResponse
    {
        $restaurant = $this->tenantContext->restaurant();
        $membership = $this->tenantContext->membership();

        return response()->json([
            'restaurant' => new RestaurantResource($restaurant),
            'role' => $membership?->role?->name,
            'permissions' => $membership?->effectivePermissionNames() ?? [],
            'subscription' => $restaurant->activeSubscription?->only(['uuid', 'status', 'billing_cycle', 'ends_at']),
        ]);
    }

    public function menus(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Menu::class);

        $menus = Menu::query()->orderBy('id')->get();

        return response()->json([
            'data' => MenuResource::collection($menus),
        ]);
    }

    public function storeMenu(Request $request): JsonResponse
    {
        Gate::authorize('create', Menu::class);

        $validated = $request->validate([
            'name' => ['required', 'array'],
            'name.en' => ['required', 'string', 'min:2', 'max:120'],
            'name.fr' => ['nullable', 'string', 'max:120'],
            'name.ar' => ['nullable', 'string', 'max:120'],
            'display_mode' => ['nullable', 'string', 'in:standard,tv_signage,kiosk'],
        ]);

        $restaurant = $this->tenantContext->restaurant();
        $baseSlug = Str::slug($validated['name']['en']) ?: 'menu';
        $slug = $baseSlug;
        $i = 1;
        while (Menu::withTrashed()->where('slug', $slug)->exists()) {
            $slug = $baseSlug.'-'.$i++;
        }

        $menu = Menu::create([
            'restaurant_id' => $restaurant->id,
            'name' => $validated['name'],
            'slug' => $slug,
            'display_mode' => $validated['display_mode'] ?? 'standard',
            'is_active' => true,
        ]);

        return response()->json([
            'data' => new MenuResource($menu),
        ], 201);
    }

    public function showMenu(Menu $menu): JsonResponse
    {
        Gate::authorize('view', $menu);

        return response()->json([
            'data' => new MenuResource($menu),
        ]);
    }
}
