<?php

namespace App\Services;

use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuProduct;
use App\Models\MenuTheme;
use App\Models\MenuVersion;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class MenuStudioService
{
    public function __construct(
        private readonly MenuStudioSchemaValidator $validator,
        private readonly PlanQuotaService $quotas,
        private readonly FileUploadService $uploads,
        private readonly SecurityAuditService $audit,
    ) {}

    public function listThemesForRestaurant(Restaurant $restaurant): array
    {
        $themes = MenuTheme::query()->where('is_active', true)->orderBy('id')->get();
        $sub = $restaurant->activeSubscription()->with('plan')->first();
        $proEnabled = (bool) ($sub?->plan?->features['menu_studio_pro'] ?? false);

        return $themes->map(function (MenuTheme $theme) use ($proEnabled) {
            $tier = $theme->default_schema['tier'] ?? 'standard';

            return [
                'id' => $theme->id,
                'code' => $theme->code,
                'name' => $theme->name,
                'description' => $theme->description,
                'tier' => $tier,
                'allowed_for_plan' => $tier !== 'pro' || $proEnabled,
                'default_schema' => $theme->default_schema,
            ];
        })->all();
    }

    public function getWorkspace(Menu $menu): array
    {
        $this->syncMissingCatalogItems($menu);

        $menu->load([
            'theme:id,code,name,default_schema',
            'versions' => fn ($q) => $q->with('author:id,name,email')->limit(30),
        ]);

        $menuCategories = MenuCategory::query()
            ->where('menu_id', $menu->id)
            ->with(['category' => fn ($q) => $q->select('id', 'name', 'description', 'is_active', 'sort_order')])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->filter(fn (MenuCategory $mc) => $mc->category !== null)
            ->values();

        $menuProducts = MenuProduct::query()
            ->where('menu_id', $menu->id)
            ->with([
                'product' => fn ($q) => $q->with(['images', 'variations', 'extras']),
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->filter(fn (MenuProduct $mp) => $mp->product !== null)
            ->values();

        return [
            'menu' => $menu,
            'menu_categories' => $menuCategories,
            'menu_products' => $menuProducts,
            'themes' => $this->listThemesForRestaurant($menu->restaurant),
        ];
    }

    public function syncMissingCatalogItems(Menu $menu): void
    {
        $existingCategoryIds = MenuCategory::query()
            ->where('menu_id', $menu->id)
            ->pluck('category_id')
            ->all();

        $missingCategories = Category::query()
            ->where('restaurant_id', $menu->restaurant_id)
            ->whereNotIn('id', $existingCategoryIds)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $maxCatSort = (int) (MenuCategory::query()->where('menu_id', $menu->id)->max('sort_order') ?? 0);
        foreach ($missingCategories as $cat) {
            MenuCategory::create([
                'restaurant_id' => $menu->restaurant_id,
                'menu_id' => $menu->id,
                'category_id' => $cat->id,
                'sort_order' => ++$maxCatSort,
                'is_visible' => $cat->is_active,
            ]);
        }

        $existingProductIds = MenuProduct::query()
            ->where('menu_id', $menu->id)
            ->pluck('product_id')
            ->all();

        $missingProducts = Product::query()
            ->where('restaurant_id', $menu->restaurant_id)
            ->whereNotIn('id', $existingProductIds)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $maxProdSort = (int) (MenuProduct::query()->where('menu_id', $menu->id)->max('sort_order') ?? 0);
        foreach ($missingProducts as $prod) {
            MenuProduct::create([
                'restaurant_id' => $menu->restaurant_id,
                'menu_id' => $menu->id,
                'category_id' => $prod->category_id,
                'product_id' => $prod->id,
                'sort_order' => ++$maxProdSort,
                'is_visible' => true,
                'is_featured' => (bool) $prod->is_featured,
            ]);
        }
    }

    public function createMenu(Restaurant $restaurant, array $data, User $actor, Request $request): Menu
    {
        $this->quotas->assertCanAddMenu($restaurant);

        $theme = isset($data['theme_id'])
            ? MenuTheme::query()->where('is_active', true)->findOrFail($data['theme_id'])
            : (MenuTheme::query()->where('code', 'atelier_editorial')->first()
                ?? MenuTheme::query()->where('is_active', true)->first());

        if ($theme !== null) {
            $this->quotas->assertCanUseTheme($restaurant, $theme);
        }

        $initialSchema = $this->validator->validateAndSanitize($theme?->default_schema ?? $this->fallbackSchema());

        return DB::transaction(function () use ($restaurant, $data, $theme, $initialSchema, $actor, $request) {
            $slug = $this->resolveUniqueSlug($restaurant, $data['slug'] ?? $data['name']['en']);

            if (! empty($data['is_default'])) {
                Menu::query()->where('restaurant_id', $restaurant->id)->update(['is_default' => false]);
            }

            $menu = Menu::create([
                'restaurant_id' => $restaurant->id,
                'theme_id' => $theme?->id,
                'name' => $data['name'],
                'slug' => $slug,
                'description' => $data['description'] ?? null,
                'is_default' => (bool) ($data['is_default'] ?? ! Menu::query()->where('restaurant_id', $restaurant->id)->exists()),
                'is_active' => true,
                'status' => 'draft',
                'display_mode' => $data['display_mode'] ?? 'standard',
                'default_locale' => $data['default_locale'] ?? $restaurant->default_locale ?? 'en',
                'availability_schedule' => $data['availability_schedule'] ?? null,
                'seo_meta' => $data['seo_meta'] ?? null,
                'draft_config' => $initialSchema,
            ]);

            MenuVersion::create([
                'restaurant_id' => $restaurant->id,
                'menu_id' => $menu->id,
                'version_number' => 1,
                'config_json' => $initialSchema,
                'change_summary' => 'Initial draft created from '.($theme?->code ?? 'system_default'),
                'created_by' => $actor->id,
                'is_published' => false,
            ]);

            $this->syncMissingCatalogItems($menu);

            $this->audit->recordAudit(
                'menu.created',
                'restaurant_user',
                $actor,
                $restaurant->id,
                Menu::class,
                $menu->id,
                null,
                ['slug' => $menu->slug, 'theme' => $theme?->code ?? 'system_default'],
                $request
            );

            return $menu->fresh(['theme']);
        });
    }

    public function duplicateMenu(Menu $source, User $actor, Request $request): Menu
    {
        $restaurant = $source->restaurant;
        $this->quotas->assertCanAddMenu($restaurant);

        return DB::transaction(function () use ($source, $restaurant, $actor, $request) {
            $slug = $this->resolveUniqueSlug($restaurant, $source->slug.'-copy');

            $name = $source->name ?? ['en' => 'Menu'];
            foreach ($name as $loc => $val) {
                if (is_string($val)) {
                    $name[$loc] = $val.' (Copy)';
                }
            }

            $config = $source->draft_config ?? $source->published_config;

            $copy = Menu::create([
                'restaurant_id' => $restaurant->id,
                'theme_id' => $source->theme_id,
                'name' => $name,
                'slug' => $slug,
                'description' => $source->description,
                'is_default' => false,
                'is_active' => true,
                'status' => 'draft',
                'display_mode' => $source->display_mode,
                'default_locale' => $source->default_locale,
                'availability_schedule' => $source->availability_schedule,
                'seo_meta' => $source->seo_meta,
                'draft_config' => $config,
                'published_config' => null,
                'published_version' => 0,
            ]);

            foreach ($source->menuCategories()->get() as $mc) {
                MenuCategory::create([
                    'restaurant_id' => $restaurant->id,
                    'menu_id' => $copy->id,
                    'category_id' => $mc->category_id,
                    'sort_order' => $mc->sort_order,
                    'is_visible' => $mc->is_visible,
                ]);
            }

            foreach ($source->menuProducts()->get() as $mp) {
                MenuProduct::create([
                    'restaurant_id' => $restaurant->id,
                    'menu_id' => $copy->id,
                    'category_id' => $mp->category_id,
                    'product_id' => $mp->product_id,
                    'sort_order' => $mp->sort_order,
                    'is_visible' => $mp->is_visible,
                    'is_featured' => $mp->is_featured,
                ]);
            }

            if (is_array($config)) {
                MenuVersion::create([
                    'restaurant_id' => $restaurant->id,
                    'menu_id' => $copy->id,
                    'version_number' => 1,
                    'config_json' => $config,
                    'change_summary' => "Duplicated from {$source->slug}",
                    'created_by' => $actor->id,
                    'is_published' => false,
                ]);
            }

            $this->audit->recordAudit(
                'menu.duplicated',
                'restaurant_user',
                $actor,
                $restaurant->id,
                Menu::class,
                $copy->id,
                ['source_menu_id' => $source->id],
                ['slug' => $copy->slug],
                $request
            );

            return $copy->fresh(['theme']);
        });
    }

    public function saveDraft(Menu $menu, array $data, User $actor, Request $request): Menu
    {
        $restaurant = $menu->restaurant;

        $sanitizedConfig = null;
        if (isset($data['draft_config'])) {
            $sanitizedConfig = $this->validator->validateAndSanitize($data['draft_config']);
        }

        if (isset($data['theme_id']) && (int) $data['theme_id'] !== (int) $menu->theme_id) {
            $theme = MenuTheme::query()->where('is_active', true)->findOrFail($data['theme_id']);
            $this->quotas->assertCanUseTheme($restaurant, $theme);
        }

        return DB::transaction(function () use ($menu, $restaurant, $data, $sanitizedConfig, $actor, $request) {
            $updates = [];
            foreach (['name', 'description', 'theme_id', 'display_mode', 'default_locale', 'availability_schedule', 'seo_meta', 'is_active'] as $field) {
                if (array_key_exists($field, $data)) {
                    $updates[$field] = $data[$field];
                }
            }

            if (! empty($data['slug']) && $data['slug'] !== $menu->slug) {
                $updates['slug'] = $this->resolveUniqueSlug($restaurant, $data['slug'], $menu->id);
            }

            if (array_key_exists('is_default', $data) && $data['is_default']) {
                Menu::query()->where('restaurant_id', $restaurant->id)->where('id', '!=', $menu->id)->update(['is_default' => false]);
                $updates['is_default'] = true;
            }

            if ($sanitizedConfig !== null) {
                $updates['draft_config'] = $sanitizedConfig;
            }

            $menu->update($updates);

            if (isset($data['categories']) || isset($data['products'])) {
                $this->applyCatalogOrdering(
                    $menu,
                    $data['categories'] ?? [],
                    $data['products'] ?? []
                );
            }

            if ($sanitizedConfig !== null) {
                $nextVersion = (int) ($menu->versions()->max('version_number') ?? 0) + 1;
                MenuVersion::create([
                    'restaurant_id' => $restaurant->id,
                    'menu_id' => $menu->id,
                    'version_number' => $nextVersion,
                    'config_json' => $sanitizedConfig,
                    'change_summary' => $data['change_summary'] ?? 'Saved draft design',
                    'created_by' => $actor->id,
                    'is_published' => false,
                ]);
            }

            $this->audit->recordAudit(
                'menu.draft_saved',
                'restaurant_user',
                $actor,
                $restaurant->id,
                Menu::class,
                $menu->id,
                null,
                ['updated_fields' => array_keys($updates)],
                $request
            );

            return $menu->fresh(['theme', 'versions']);
        });
    }

    /**
     * Updates menu-specific category/product ordering and visibility WITHOUT mutating global catalog tables.
     */
    public function applyCatalogOrdering(Menu $menu, array $categories, array $products): void
    {
        foreach ($categories as $idx => $item) {
            $categoryId = (int) ($item['category_id'] ?? 0);
            $belongs = Category::query()->where('restaurant_id', $menu->restaurant_id)->where('id', $categoryId)->exists();
            if (! $belongs) {
                throw ValidationException::withMessages(['categories' => ["Category [{$categoryId}] does not belong to this restaurant."]]);
            }

            MenuCategory::updateOrCreate(
                ['menu_id' => $menu->id, 'category_id' => $categoryId],
                [
                    'restaurant_id' => $menu->restaurant_id,
                    'sort_order' => (int) ($item['sort_order'] ?? ($idx + 1)),
                    'is_visible' => (bool) ($item['is_visible'] ?? true),
                ]
            );
        }

        foreach ($products as $idx => $item) {
            $productId = (int) ($item['product_id'] ?? 0);
            $product = Product::query()->where('restaurant_id', $menu->restaurant_id)->find($productId);
            if (! $product) {
                throw ValidationException::withMessages(['products' => ["Product [{$productId}] does not belong to this restaurant."]]);
            }

            MenuProduct::updateOrCreate(
                ['menu_id' => $menu->id, 'product_id' => $productId],
                [
                    'restaurant_id' => $menu->restaurant_id,
                    'category_id' => $product->category_id,
                    'sort_order' => (int) ($item['sort_order'] ?? ($idx + 1)),
                    'is_visible' => (bool) ($item['is_visible'] ?? true),
                    'is_featured' => (bool) ($item['is_featured'] ?? $product->is_featured),
                ]
            );
        }
    }

    public function publish(Menu $menu, ?string $summary, User $actor, Request $request): Menu
    {
        $restaurant = $menu->restaurant;
        $this->quotas->assertSubscriptionAllowsMutations($restaurant);

        $config = $menu->draft_config;
        if (! is_array($config)) {
            $theme = $menu->theme
                ?? MenuTheme::query()->where('code', 'atelier_editorial')->first()
                ?? MenuTheme::query()->where('is_active', true)->first();
            $config = $theme?->default_schema ?? $this->fallbackSchema();
        }
        $validatedConfig = $this->validator->validateAndSanitize($config);

        return DB::transaction(function () use ($menu, $restaurant, $validatedConfig, $summary, $actor, $request) {
            $nextPublishedVersion = (int) $menu->published_version + 1;
            $nextHistoryNumber = (int) ($menu->versions()->max('version_number') ?? 0) + 1;

            $menu->forceFill([
                'status' => 'published',
                'is_active' => true,
                'draft_config' => $validatedConfig,
                'published_config' => $validatedConfig,
                'published_version' => $nextPublishedVersion,
                'published_at' => now(),
                'published_by' => $actor->id,
            ])->save();

            MenuVersion::create([
                'restaurant_id' => $restaurant->id,
                'menu_id' => $menu->id,
                'version_number' => $nextHistoryNumber,
                'config_json' => $validatedConfig,
                'change_summary' => $summary ?: "Published release v{$nextPublishedVersion}",
                'created_by' => $actor->id,
                'is_published' => true,
            ]);

            $this->audit->recordAudit(
                'menu.published',
                'restaurant_user',
                $actor,
                $restaurant->id,
                Menu::class,
                $menu->id,
                null,
                ['published_version' => $nextPublishedVersion],
                $request
            );

            return $menu->fresh(['theme', 'versions']);
        });
    }

    public function unpublish(Menu $menu, User $actor, Request $request): Menu
    {
        $oldStatus = $menu->status;
        $menu->forceFill(['status' => 'draft'])->save();

        $this->audit->recordAudit(
            'menu.unpublished',
            'restaurant_user',
            $actor,
            $menu->restaurant_id,
            Menu::class,
            $menu->id,
            ['status' => $oldStatus],
            ['status' => 'draft'],
            $request
        );

        return $menu->fresh();
    }

    public function archive(Menu $menu, User $actor, Request $request): Menu
    {
        $oldStatus = $menu->status;
        $menu->forceFill([
            'status' => 'archived',
            'is_active' => false,
            'is_default' => false,
        ])->save();

        $this->audit->recordAudit(
            'menu.archived',
            'restaurant_user',
            $actor,
            $menu->restaurant_id,
            Menu::class,
            $menu->id,
            ['status' => $oldStatus],
            ['status' => 'archived'],
            $request
        );

        return $menu->fresh();
    }

    public function restoreVersion(Menu $menu, MenuVersion $version, User $actor, Request $request): Menu
    {
        $validatedConfig = $this->validator->validateAndSanitize($version->config_json);

        return DB::transaction(function () use ($menu, $version, $validatedConfig, $actor, $request) {
            $nextNumber = (int) ($menu->versions()->max('version_number') ?? 0) + 1;

            $menu->forceFill([
                'draft_config' => $validatedConfig,
            ])->save();

            MenuVersion::create([
                'restaurant_id' => $menu->restaurant_id,
                'menu_id' => $menu->id,
                'version_number' => $nextNumber,
                'config_json' => $validatedConfig,
                'change_summary' => "Restored from version #{$version->version_number}",
                'created_by' => $actor->id,
                'is_published' => false,
            ]);

            $this->audit->recordAudit(
                'menu.version_restored',
                'restaurant_user',
                $actor,
                $menu->restaurant_id,
                Menu::class,
                $menu->id,
                null,
                ['restored_version_id' => $version->id, 'restored_version_number' => $version->version_number],
                $request
            );

            return $menu->fresh(['theme', 'versions']);
        });
    }

    public function uploadBanner(Menu $menu, UploadedFile $file, User $actor, Request $request): Menu
    {
        $path = $this->uploads->storeTenantImage($file, $menu->restaurant, 'menus', $actor, $request, 4096);
        $config = $menu->draft_config ?? ($menu->theme?->default_schema ?? []);
        $oldPath = $config['branding']['banner_image_path'] ?? null;
        $config['branding']['banner_image_path'] = $path;

        $validated = $this->validator->validateAndSanitize($config);
        $menu->forceFill(['draft_config' => $validated])->save();
        $this->uploads->deletePublicFile($oldPath, $menu->restaurant);

        $this->audit->recordAudit(
            'menu.banner_uploaded',
            'restaurant_user',
            $actor,
            $menu->restaurant_id,
            Menu::class,
            $menu->id,
            ['banner' => $oldPath],
            ['banner' => $path],
            $request
        );

        return $menu->fresh();
    }

    private function resolveUniqueSlug(Restaurant $restaurant, string $candidate, ?int $ignoreMenuId = null): string
    {
        $base = Str::slug($candidate) ?: 'menu';
        $slug = $base;
        $suffix = 1;

        while (
            Menu::withTrashed()
                ->where('restaurant_id', $restaurant->id)
                ->when($ignoreMenuId, fn ($q) => $q->where('id', '!=', $ignoreMenuId))
                ->where('slug', $slug)
                ->exists()
        ) {
            $slug = $base.'-'.$suffix++;
        }

        return $slug;
    }

    /**
     * Baseline validated Menu Studio schema when database themes have not been seeded yet.
     *
     * @return array<string, mixed>
     */
    private function fallbackSchema(): array
    {
        return [
            'schema_version' => 1,
            'tier' => 'standard',
            'palette' => [
                'background' => '#F8FAFC',
                'surface' => '#FFFFFF',
                'primary' => '#3B82F6',
                'accent' => '#06B6D4',
                'text' => '#0F172A',
                'muted' => '#64748B',
            ],
            'typography' => [
                'heading_font' => 'Plus Jakarta Sans',
                'body_font' => 'Inter',
                'arabic_font' => 'Cairo',
            ],
            'layout' => [
                'category_style' => 'sticky_pills',
                'card_style' => 'elevated_horizontal',
                'image_position' => 'left',
                'button_style' => 'rounded',
                'columns_desktop' => 2,
                'columns_tv' => 3,
                'show_logo' => true,
                'show_search' => true,
                'show_prices' => true,
                'show_descriptions' => true,
                'show_prep_time' => true,
            ],
            'sections' => [
                ['id' => 'header', 'type' => 'header', 'visible' => true, 'show_logo' => true, 'show_search' => true, 'show_hours' => true],
                ['id' => 'banner', 'type' => 'banner', 'visible' => true],
                ['id' => 'featured', 'type' => 'featured_row', 'visible' => true],
                ['id' => 'categories', 'type' => 'category_nav', 'visible' => true],
                ['id' => 'catalog', 'type' => 'product_grid', 'visible' => true],
                ['id' => 'footer', 'type' => 'footer', 'visible' => true],
            ],
            'animations' => [
                'preset' => 'subtle_fade',
                'duration_ms' => 240,
            ],
        ];
    }
}
