<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\SignageScreen;
use App\Models\SignageSlide;
use App\Services\SignageService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RestaurantSignageController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly SignageService $signage,
    ) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', SignageScreen::class);
        $restaurant = $this->tenantContext->restaurant();

        return response()->json([
            'data' => $this->signage->listScreens($restaurant),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('manage', SignageScreen::class);
        $restaurant = $this->tenantContext->restaurant();

        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'code' => [
                'required',
                'string',
                'min:2',
                'max:40',
                'regex:/^[A-Za-z0-9_-]+$/',
                Rule::unique('signage_screens', 'code')->where('restaurant_id', $restaurant->id),
            ],
            'menu_id' => ['nullable', 'integer'],
            'resolution_preset' => ['sometimes', 'string', Rule::in(['1920x1080', '2560x1440', '3840x2160'])],
            'orientation' => ['sometimes', 'string', Rule::in(['landscape', 'portrait'])],
            'theme_preset' => ['sometimes', 'string', Rule::in(['dark_bistro', 'warm_editorial', 'clean_light', 'high_contrast_kds'])],
            'locale' => ['sometimes', 'string', Rule::in(['en', 'fr', 'ar'])],
            'slide_duration_seconds' => ['sometimes', 'integer', 'min:3', 'max:120'],
            'transition_style' => ['sometimes', 'string', Rule::in(['fade', 'slide', 'none'])],
            'refresh_interval_seconds' => ['sometimes', 'integer', 'min:10', 'max:300'],
            'is_active' => ['sometimes', 'boolean'],
            'show_prices' => ['sometimes', 'boolean'],
            'show_qr_order_callout' => ['sometimes', 'boolean'],
            'show_kitchen_ready_strip' => ['sometimes', 'boolean'],
        ]);

        $screen = $this->signage->createScreen($restaurant, $validated, $request->user(), $request);

        return response()->json(['data' => $screen], 201);
    }

    public function update(Request $request, SignageScreen $screen): JsonResponse
    {
        Gate::authorize('manage', $screen);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:120'],
            'menu_id' => ['nullable', 'integer'],
            'resolution_preset' => ['sometimes', 'string', Rule::in(['1920x1080', '2560x1440', '3840x2160'])],
            'orientation' => ['sometimes', 'string', Rule::in(['landscape', 'portrait'])],
            'theme_preset' => ['sometimes', 'string', Rule::in(['dark_bistro', 'warm_editorial', 'clean_light', 'high_contrast_kds'])],
            'locale' => ['sometimes', 'string', Rule::in(['en', 'fr', 'ar'])],
            'slide_duration_seconds' => ['sometimes', 'integer', 'min:3', 'max:120'],
            'transition_style' => ['sometimes', 'string', Rule::in(['fade', 'slide', 'none'])],
            'refresh_interval_seconds' => ['sometimes', 'integer', 'min:10', 'max:300'],
            'is_active' => ['sometimes', 'boolean'],
            'show_prices' => ['sometimes', 'boolean'],
            'show_qr_order_callout' => ['sometimes', 'boolean'],
            'show_kitchen_ready_strip' => ['sometimes', 'boolean'],
        ]);

        return response()->json([
            'data' => $this->signage->updateScreen($screen, $validated, $request->user(), $request),
        ]);
    }

    public function rotateToken(Request $request, SignageScreen $screen): JsonResponse
    {
        Gate::authorize('manage', $screen);

        return response()->json([
            'data' => $this->signage->rotateToken($screen, $request->user(), $request),
        ]);
    }

    public function storeSlide(Request $request, SignageScreen $screen): JsonResponse
    {
        Gate::authorize('manage', $screen);

        $validated = $request->validate([
            'slide_type' => ['required', 'string', Rule::in(['featured_menu', 'category_spotlight', 'promo_banner', 'kitchen_queue'])],
            'title' => ['required', 'array'],
            'title.en' => ['required', 'string', 'max:140'],
            'subtitle' => ['nullable', 'array'],
            'badge_text' => ['nullable', 'array'],
            'category_id' => ['nullable', 'integer'],
            'product_ids' => ['nullable', 'array'],
            'product_ids.*' => ['integer'],
            'image_url' => ['nullable', 'string', 'max:500'],
            'duration_seconds' => ['sometimes', 'integer', 'min:3', 'max:120'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $slide = $this->signage->addSlide($screen, $validated);

        return response()->json(['data' => $slide], 201);
    }

    public function destroySlide(SignageScreen $screen, SignageSlide $slide): JsonResponse
    {
        Gate::authorize('manage', $screen);

        if ((int) $slide->signage_screen_id !== (int) $screen->id || (int) $slide->restaurant_id !== (int) $screen->restaurant_id) {
            return response()->json(['message' => 'Slide does not belong to this screen.'], 404);
        }

        $slide->delete();

        return response()->json(['deleted' => true]);
    }

    public function destroy(SignageScreen $screen): JsonResponse
    {
        Gate::authorize('manage', $screen);
        $screen->delete();

        return response()->json(['deleted' => true]);
    }
}
