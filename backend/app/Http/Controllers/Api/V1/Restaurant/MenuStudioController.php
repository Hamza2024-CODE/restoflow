<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Enums\SupportedLocale;
use App\Http\Controllers\Controller;
use App\Models\Menu;
use App\Models\MenuVersion;
use App\Services\MenuStudioService;
use App\Services\SecurityAuditService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class MenuStudioController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly MenuStudioService $studio,
        private readonly SecurityAuditService $audit,
    ) {}

    public function themes(): JsonResponse
    {
        Gate::authorize('viewAny', Menu::class);

        return response()->json([
            'data' => $this->studio->listThemesForRestaurant($this->tenantContext->restaurant()),
        ]);
    }

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', Menu::class);

        $menus = Menu::query()
            ->with('theme:id,code,name')
            ->withCount(['versions', 'menuCategories', 'menuProducts'])
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get();

        return response()->json(['data' => $menus]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Menu::class);

        $validated = $request->validate([
            'name' => ['required', 'array'],
            'name.en' => ['required', 'string', 'min:2', 'max:120'],
            'name.fr' => ['nullable', 'string', 'max:120'],
            'name.ar' => ['nullable', 'string', 'max:120'],
            'slug' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'array'],
            'theme_id' => ['nullable', 'integer', 'exists:menu_themes,id'],
            'display_mode' => ['nullable', Rule::in(['standard', 'tv_signage', 'kiosk'])],
            'default_locale' => ['nullable', Rule::in(SupportedLocale::values())],
            'is_default' => ['sometimes', 'boolean'],
            'availability_schedule' => ['nullable', 'array'],
            'seo_meta' => ['nullable', 'array'],
        ]);

        $menu = $this->studio->createMenu(
            $this->tenantContext->restaurant(),
            $validated,
            $request->user(),
            $request
        );

        return response()->json(['message' => 'Menu created.', 'data' => $menu], 201);
    }

    public function show(Menu $menu): JsonResponse
    {
        Gate::authorize('view', $menu);

        return response()->json($this->studio->getWorkspace($menu));
    }

    public function saveDraft(Menu $menu, Request $request): JsonResponse
    {
        Gate::authorize('update', $menu);

        $validated = $request->validate([
            'name' => ['sometimes', 'array'],
            'name.en' => ['sometimes', 'string', 'min:2', 'max:120'],
            'name.fr' => ['nullable', 'string', 'max:120'],
            'name.ar' => ['nullable', 'string', 'max:120'],
            'slug' => ['sometimes', 'string', 'min:2', 'max:120'],
            'description' => ['nullable', 'array'],
            'theme_id' => ['sometimes', 'integer', 'exists:menu_themes,id'],
            'display_mode' => ['sometimes', Rule::in(['standard', 'tv_signage', 'kiosk'])],
            'default_locale' => ['sometimes', Rule::in(SupportedLocale::values())],
            'is_default' => ['sometimes', 'boolean'],
            'is_active' => ['sometimes', 'boolean'],
            'availability_schedule' => ['nullable', 'array'],
            'seo_meta' => ['nullable', 'array'],
            'draft_config' => ['sometimes', 'array'],
            'categories' => ['sometimes', 'array'],
            'products' => ['sometimes', 'array'],
            'change_summary' => ['nullable', 'string', 'max:255'],
        ]);

        $updated = $this->studio->saveDraft($menu, $validated, $request->user(), $request);

        return response()->json([
            'message' => 'Draft saved.',
            'data' => $updated,
        ]);
    }

    public function syncOrder(Menu $menu, Request $request): JsonResponse
    {
        Gate::authorize('update', $menu);

        $validated = $request->validate([
            'categories' => ['sometimes', 'array'],
            'categories.*.category_id' => ['required', 'integer'],
            'categories.*.sort_order' => ['required', 'integer', 'min:0'],
            'categories.*.is_visible' => ['required', 'boolean'],
            'products' => ['sometimes', 'array'],
            'products.*.product_id' => ['required', 'integer'],
            'products.*.sort_order' => ['required', 'integer', 'min:0'],
            'products.*.is_visible' => ['required', 'boolean'],
            'products.*.is_featured' => ['sometimes', 'boolean'],
        ]);

        $this->studio->applyCatalogOrdering(
            $menu,
            $validated['categories'] ?? [],
            $validated['products'] ?? []
        );

        return response()->json([
            'message' => 'Menu item ordering updated.',
            ...$this->studio->getWorkspace($menu),
        ]);
    }

    public function publish(Menu $menu, Request $request): JsonResponse
    {
        Gate::authorize('publish', $menu);

        $validated = $request->validate([
            'change_summary' => ['nullable', 'string', 'max:255'],
        ]);

        $published = $this->studio->publish(
            $menu,
            $validated['change_summary'] ?? null,
            $request->user(),
            $request
        );

        return response()->json([
            'message' => 'Menu published successfully.',
            'data' => $published,
        ]);
    }

    public function unpublish(Menu $menu, Request $request): JsonResponse
    {
        Gate::authorize('publish', $menu);
        $updated = $this->studio->unpublish($menu, $request->user(), $request);

        return response()->json(['message' => 'Menu unpublished.', 'data' => $updated]);
    }

    public function archive(Menu $menu, Request $request): JsonResponse
    {
        Gate::authorize('delete', $menu);
        $updated = $this->studio->archive($menu, $request->user(), $request);

        return response()->json(['message' => 'Menu archived.', 'data' => $updated]);
    }

    public function duplicate(Menu $menu, Request $request): JsonResponse
    {
        Gate::authorize('create', Menu::class);
        $copy = $this->studio->duplicateMenu($menu, $request->user(), $request);

        return response()->json(['message' => 'Menu duplicated.', 'data' => $copy], 201);
    }

    public function restoreVersion(Menu $menu, MenuVersion $version, Request $request): JsonResponse
    {
        Gate::authorize('update', $menu);

        if ((int) $version->menu_id !== (int) $menu->id) {
            $this->audit->recordSecurityEvent('cross_tenant_blocked', 'high', $request->user(), $menu->restaurant_id, $request, [
                'target_menu_version_id' => $version->id,
                'menu_id' => $menu->id,
            ]);

            return response()->json(['message' => 'Menu version not found.'], 404);
        }

        $restored = $this->studio->restoreVersion($menu, $version, $request->user(), $request);

        return response()->json(['message' => 'Version restored into draft.', 'data' => $restored]);
    }

    public function uploadBanner(Menu $menu, Request $request): JsonResponse
    {
        Gate::authorize('update', $menu);

        $request->validate([
            'file' => ['required', 'file', 'max:4096'],
        ]);

        $updated = $this->studio->uploadBanner($menu, $request->file('file'), $request->user(), $request);

        return response()->json(['message' => 'Menu banner uploaded.', 'data' => $updated]);
    }

    public function destroy(Menu $menu, Request $request): JsonResponse
    {
        Gate::authorize('delete', $menu);
        $menu->delete();

        $this->audit->recordAudit(
            'menu.deleted',
            'restaurant_user',
            $request->user(),
            $this->tenantContext->restaurantId(),
            Menu::class,
            $menu->id,
            null,
            null,
            $request
        );

        return response()->json(['message' => 'Menu deleted.']);
    }
}
