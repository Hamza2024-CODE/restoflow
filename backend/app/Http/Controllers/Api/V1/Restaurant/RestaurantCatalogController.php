<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\KitchenStation;
use App\Models\Menu;
use App\Models\Product;
use App\Models\ProductExtra;
use App\Models\ProductImage;
use App\Models\ProductVariation;
use App\Services\FileUploadService;
use App\Services\RestaurantManagementService;
use App\Services\SecurityAuditService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RestaurantCatalogController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly RestaurantManagementService $service,
        private readonly FileUploadService $uploads,
        private readonly SecurityAuditService $audit,
    ) {}

    public function categories(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Category::class);
        $perPage = max(1, min(100, (int) $request->query('per_page', 50)));

        $query = Category::query()
            ->withCount('products')
            ->orderBy('sort_order')
            ->orderBy('id');

        return response()->json($query->paginate($perPage));
    }

    public function storeCategory(Request $request): JsonResponse
    {
        Gate::authorize('create', Category::class);

        $validated = $request->validate([
            'menu_id' => ['nullable', 'integer'],
            'kitchen_station_id' => ['nullable', 'integer', 'min:1'],
            'name' => ['required', 'array'],
            'name.en' => ['required', 'string', 'min:2', 'max:120'],
            'name.fr' => ['nullable', 'string', 'max:120'],
            'name.ar' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'array'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (! empty($validated['menu_id'])) {
            $menuExists = Menu::query()->where('id', $validated['menu_id'])->exists();
            if (! $menuExists) {
                return response()->json(['message' => 'Menu does not belong to this restaurant.'], 422);
            }
        }

        if (! empty($validated['kitchen_station_id'])) {
            $stationExists = KitchenStation::query()->where('id', $validated['kitchen_station_id'])->exists();
            if (! $stationExists) {
                return response()->json(['message' => 'Kitchen station does not belong to this restaurant.'], 422);
            }
        }

        $restaurantId = $this->tenantContext->restaurantId();
        $category = Category::create([
            ...$validated,
            'restaurant_id' => $restaurantId,
        ]);

        $this->audit->recordAudit(
            'category.created',
            'restaurant_user',
            $request->user(),
            $restaurantId,
            Category::class,
            $category->id,
            null,
            ['name' => $category->name],
            $request
        );

        return response()->json(['message' => 'Category created.', 'data' => $category], 201);
    }

    public function updateCategory(Category $category, Request $request): JsonResponse
    {
        Gate::authorize('update', $category);

        $validated = $request->validate([
            'kitchen_station_id' => ['nullable', 'integer', 'min:1'],
            'name' => ['sometimes', 'array'],
            'name.en' => ['sometimes', 'string', 'min:2', 'max:120'],
            'name.fr' => ['nullable', 'string', 'max:120'],
            'name.ar' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'array'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (! empty($validated['kitchen_station_id'])) {
            $stationExists = KitchenStation::query()->where('id', $validated['kitchen_station_id'])->exists();
            if (! $stationExists) {
                return response()->json(['message' => 'Kitchen station does not belong to this restaurant.'], 422);
            }
        }

        $old = $category->only(array_keys($validated));
        $category->update($validated);

        $this->audit->recordAudit(
            'category.updated',
            'restaurant_user',
            $request->user(),
            $this->tenantContext->restaurantId(),
            Category::class,
            $category->id,
            $old,
            $validated,
            $request
        );

        return response()->json(['message' => 'Category updated.', 'data' => $category->fresh()]);
    }

    public function deleteCategory(Category $category, Request $request): JsonResponse
    {
        Gate::authorize('delete', $category);
        $category->delete();

        $this->audit->recordAudit(
            'category.deleted',
            'restaurant_user',
            $request->user(),
            $this->tenantContext->restaurantId(),
            Category::class,
            $category->id,
            null,
            null,
            $request
        );

        return response()->json(['message' => 'Category removed.']);
    }

    public function products(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Product::class);
        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        $query = Product::query()
            ->with(['category:id,name', 'images', 'variations', 'extras'])
            ->orderBy('sort_order')
            ->orderBy('id');

        if ($categoryId = $request->query('category_id')) {
            $query->where('category_id', (int) $categoryId);
        }

        if ($request->has('is_available') && $request->query('is_available') !== '') {
            $query->where('is_available', filter_var($request->query('is_available'), FILTER_VALIDATE_BOOLEAN));
        }

        if ($search = $request->query('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('sku', 'like', "%{$search}%")
                    ->orWhere('name->en', 'like', "%{$search}%")
                    ->orWhere('name->fr', 'like', "%{$search}%")
                    ->orWhere('name->ar', 'like', "%{$search}%");
            });
        }

        return response()->json($query->paginate($perPage));
    }

    public function storeProduct(Request $request): JsonResponse
    {
        Gate::authorize('create', Product::class);

        $validated = $request->validate([
            'category_id' => ['required', 'integer'],
            'kitchen_station_id' => ['nullable', 'integer', 'min:1'],
            'sku' => ['nullable', 'string', 'max:64'],
            'name' => ['required', 'array'],
            'name.en' => ['required', 'string', 'min:2', 'max:160'],
            'name.fr' => ['nullable', 'string', 'max:160'],
            'name.ar' => ['nullable', 'string', 'max:160'],
            'description' => ['nullable', 'array'],
            'base_price_minor' => ['required', 'integer', 'min:0'],
            'compare_at_price_minor' => ['nullable', 'integer', 'min:0'],
            'prep_time_minutes' => ['nullable', 'integer', 'min:1', 'max:240'],
            'calories' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'allergens' => ['nullable', 'array'],
            'tags' => ['nullable', 'array'],
            'is_available' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        $product = $this->service->createProduct(
            $this->tenantContext->restaurant(),
            $validated,
            $request->user(),
            $request
        );

        return response()->json(['message' => 'Product created.', 'data' => $product], 201);
    }

    public function showProduct(Product $product): JsonResponse
    {
        Gate::authorize('view', $product);

        return response()->json([
            'data' => $product->load(['category', 'images', 'variations', 'extras']),
        ]);
    }

    public function updateProduct(Product $product, Request $request): JsonResponse
    {
        Gate::authorize('update', $product);

        $validated = $request->validate([
            'category_id' => ['sometimes', 'integer'],
            'kitchen_station_id' => ['nullable', 'integer', 'min:1'],
            'sku' => ['nullable', 'string', 'max:64'],
            'name' => ['sometimes', 'array'],
            'description' => ['nullable', 'array'],
            'base_price_minor' => ['sometimes', 'integer', 'min:0'],
            'compare_at_price_minor' => ['nullable', 'integer', 'min:0'],
            'prep_time_minutes' => ['nullable', 'integer', 'min:1', 'max:240'],
            'calories' => ['nullable', 'integer', 'min:0'],
            'allergens' => ['nullable', 'array'],
            'tags' => ['nullable', 'array'],
            'is_available' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        if (isset($validated['category_id'])) {
            $categoryExists = Category::query()->where('id', $validated['category_id'])->exists();
            if (! $categoryExists) {
                return response()->json(['message' => 'Category does not belong to this restaurant.'], 422);
            }
        }

        if (! empty($validated['kitchen_station_id'])) {
            $stationExists = KitchenStation::query()->where('id', $validated['kitchen_station_id'])->exists();
            if (! $stationExists) {
                return response()->json(['message' => 'Kitchen station does not belong to this restaurant.'], 422);
            }
        }

        $old = $product->only(array_keys($validated));
        $product->update($validated);

        $this->audit->recordAudit(
            'product.updated',
            'restaurant_user',
            $request->user(),
            $this->tenantContext->restaurantId(),
            Product::class,
            $product->id,
            $old,
            $validated,
            $request
        );

        return response()->json(['message' => 'Product updated.', 'data' => $product->fresh(['category', 'images', 'variations', 'extras'])]);
    }

    public function toggleAvailability(Product $product, Request $request): JsonResponse
    {
        Gate::authorize('update', $product);
        $validated = $request->validate(['is_available' => ['required', 'boolean']]);
        $old = $product->is_available;
        $product->forceFill(['is_available' => $validated['is_available']])->save();

        $this->audit->recordAudit(
            'product.availability_toggled',
            'restaurant_user',
            $request->user(),
            $this->tenantContext->restaurantId(),
            Product::class,
            $product->id,
            ['is_available' => $old],
            ['is_available' => $validated['is_available']],
            $request
        );

        return response()->json(['message' => 'Product availability updated.', 'data' => $product]);
    }

    public function deleteProduct(Product $product, Request $request): JsonResponse
    {
        Gate::authorize('delete', $product);
        $product->delete();

        $this->audit->recordAudit(
            'product.deleted',
            'restaurant_user',
            $request->user(),
            $this->tenantContext->restaurantId(),
            Product::class,
            $product->id,
            null,
            null,
            $request
        );

        return response()->json(['message' => 'Product removed.']);
    }

    public function uploadImage(Product $product, Request $request): JsonResponse
    {
        Gate::authorize('update', $product);

        $validated = $request->validate([
            'file' => ['required', 'file', 'max:3072'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        $image = $this->service->uploadProductImage(
            $this->tenantContext->restaurant(),
            $product,
            $request->file('file'),
            (bool) ($validated['is_primary'] ?? false),
            $request->user(),
            $request
        );

        return response()->json(['message' => 'Image uploaded.', 'data' => $image], 201);
    }

    public function setPrimaryImage(Product $product, ProductImage $image): JsonResponse
    {
        Gate::authorize('update', $product);
        if ((int) $image->product_id !== (int) $product->id) {
            return response()->json(['message' => 'Image not found for product.'], 404);
        }

        DB::transaction(function () use ($product, $image): void {
            ProductImage::query()->where('product_id', $product->id)->update(['is_primary' => false]);
            $image->forceFill(['is_primary' => true])->save();
        });

        return response()->json(['message' => 'Primary image updated.', 'data' => $image->fresh()]);
    }

    public function deleteImage(Product $product, ProductImage $image): JsonResponse
    {
        Gate::authorize('update', $product);
        if ((int) $image->product_id !== (int) $product->id) {
            return response()->json(['message' => 'Image not found for product.'], 404);
        }

        $this->uploads->deletePublicFile($image->path, $this->tenantContext->restaurant());
        $image->delete();

        return response()->json(['message' => 'Image deleted.']);
    }

    public function uploadModel3d(Product $product, Request $request): JsonResponse
    {
        Gate::authorize('update', $product);

        $request->validate([
            'file' => ['required', 'file', 'max:20480'],
            'auto_rotate' => ['sometimes', 'boolean'],
            'scale' => ['sometimes', 'numeric', 'min:0.25', 'max:3'],
        ]);

        $restaurant = $this->tenantContext->restaurant();
        $path = $this->uploads->storeTenant3dModel($request->file('file'), $restaurant, $request->user(), $request);
        $oldPath = $product->model_3d_path;

        $product->forceFill([
            'model_3d_path' => $path,
            'model_3d_config' => [
                'auto_rotate' => $request->boolean('auto_rotate', true),
                'scale' => (float) $request->input('scale', 1.0),
            ],
        ])->save();

        $this->uploads->deletePublicFile($oldPath, $restaurant);

        $this->audit->recordAudit(
            'product.model_3d_uploaded',
            'restaurant_user',
            $request->user(),
            $restaurant->id,
            Product::class,
            $product->id,
            ['model_3d_path' => $oldPath],
            ['model_3d_path' => $path],
            $request
        );

        return response()->json(['message' => '3D dish model uploaded.', 'data' => $product->fresh(['category', 'images', 'variations', 'extras'])], 201);
    }

    public function deleteModel3d(Product $product, Request $request): JsonResponse
    {
        Gate::authorize('update', $product);

        $restaurant = $this->tenantContext->restaurant();
        $oldPath = $product->model_3d_path;
        $this->uploads->deletePublicFile($oldPath, $restaurant);

        $product->forceFill([
            'model_3d_path' => null,
            'model_3d_config' => null,
        ])->save();

        $this->audit->recordAudit(
            'product.model_3d_deleted',
            'restaurant_user',
            $request->user(),
            $restaurant->id,
            Product::class,
            $product->id,
            ['model_3d_path' => $oldPath],
            null,
            $request
        );

        return response()->json(['message' => '3D dish model removed.', 'data' => $product->fresh()]);
    }

    public function storeVariation(Product $product, Request $request): JsonResponse
    {
        Gate::authorize('update', $product);

        $validated = $request->validate([
            'name' => ['required', 'array'],
            'name.en' => ['required', 'string', 'min:1', 'max:120'],
            'name.fr' => ['nullable', 'string', 'max:120'],
            'name.ar' => ['nullable', 'string', 'max:120'],
            'pricing_mode' => ['sometimes', Rule::in(['override', 'delta'])],
            'price_minor' => ['required', 'integer', 'min:0'],
            'price_delta_minor' => ['sometimes', 'integer'],
            'is_default' => ['sometimes', 'boolean'],
            'is_available' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        $variation = $this->service->addProductVariation($this->tenantContext->restaurant(), $product, $validated);

        return response()->json(['message' => 'Variation added.', 'data' => $variation], 201);
    }

    public function updateVariation(Product $product, ProductVariation $variation, Request $request): JsonResponse
    {
        Gate::authorize('update', $product);
        if ((int) $variation->product_id !== (int) $product->id) {
            return response()->json(['message' => 'Variation not found for product.'], 404);
        }

        $validated = $request->validate([
            'name' => ['sometimes', 'array'],
            'pricing_mode' => ['sometimes', Rule::in(['override', 'delta'])],
            'price_minor' => ['sometimes', 'integer', 'min:0'],
            'price_delta_minor' => ['sometimes', 'integer'],
            'is_default' => ['sometimes', 'boolean'],
            'is_available' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        $variation->update($validated);

        return response()->json(['message' => 'Variation updated.', 'data' => $variation->fresh()]);
    }

    public function deleteVariation(Product $product, ProductVariation $variation): JsonResponse
    {
        Gate::authorize('update', $product);
        if ((int) $variation->product_id !== (int) $product->id) {
            return response()->json(['message' => 'Variation not found for product.'], 404);
        }

        $variation->delete();

        return response()->json(['message' => 'Variation removed.']);
    }

    public function storeExtra(Product $product, Request $request): JsonResponse
    {
        Gate::authorize('update', $product);

        $validated = $request->validate([
            'extra_group_name' => ['nullable', 'array'],
            'name' => ['required', 'array'],
            'name.en' => ['required', 'string', 'min:1', 'max:120'],
            'name.fr' => ['nullable', 'string', 'max:120'],
            'name.ar' => ['nullable', 'string', 'max:120'],
            'price_minor' => ['required', 'integer', 'min:0'],
            'max_quantity' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'is_available' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        $extra = $this->service->addProductExtra($this->tenantContext->restaurant(), $product, $validated);

        return response()->json(['message' => 'Extra added.', 'data' => $extra], 201);
    }

    public function updateExtra(Product $product, ProductExtra $extra, Request $request): JsonResponse
    {
        Gate::authorize('update', $product);
        if ((int) $extra->product_id !== (int) $product->id) {
            return response()->json(['message' => 'Extra not found for product.'], 404);
        }

        $validated = $request->validate([
            'extra_group_name' => ['nullable', 'array'],
            'name' => ['sometimes', 'array'],
            'price_minor' => ['sometimes', 'integer', 'min:0'],
            'max_quantity' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'is_available' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        $extra->update($validated);

        return response()->json(['message' => 'Extra updated.', 'data' => $extra->fresh()]);
    }

    public function deleteExtra(Product $product, ProductExtra $extra): JsonResponse
    {
        Gate::authorize('update', $product);
        if ((int) $extra->product_id !== (int) $product->id) {
            return response()->json(['message' => 'Extra not found for product.'], 404);
        }

        $extra->delete();

        return response()->json(['message' => 'Extra removed.']);
    }
}
