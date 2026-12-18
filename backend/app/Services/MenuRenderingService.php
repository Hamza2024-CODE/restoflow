<?php

namespace App\Services;

use App\Enums\RestaurantStatus;
use App\Models\Category;
use App\Models\Menu;
use App\Models\MenuCategory;
use App\Models\MenuProduct;
use App\Models\Product;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use Carbon\CarbonImmutable;

class MenuRenderingService
{
    /**
     * Resolves a published, visible, operational public digital menu without exposing private tenant data.
     *
     * @return array<string, mixed>|null
     */
    public function resolvePublicMenu(string $restaurantSlug, ?string $menuSlug = null): ?array
    {
        $restaurant = Restaurant::query()
            ->where('slug', $restaurantSlug)
            ->whereIn('status', [RestaurantStatus::ACTIVE->value, RestaurantStatus::APPROVED->value])
            ->first();

        if (! $restaurant) {
            return null;
        }

        $menuQuery = Menu::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('status', 'published')
            ->where('is_active', true);

        $menu = $menuSlug
            ? (clone $menuQuery)->where('slug', $menuSlug)->first()
            : (clone $menuQuery)->orderByDesc('is_default')->orderBy('id')->first();

        if (! $menu || ! is_array($menu->published_config)) {
            return null;
        }

        if (! $this->isScheduleCurrentlyVisible($menu->availability_schedule, $restaurant->timezone)) {
            return null;
        }

        $availableMenus = Menu::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('status', 'published')
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('id')
            ->get(['slug', 'name', 'display_mode'])
            ->map(fn (Menu $m) => [
                'slug' => $m->slug,
                'name' => $m->name,
                'display_mode' => $m->display_mode,
            ])
            ->values();

        $settings = RestaurantSetting::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->first();

        $categories = $this->buildVisibleCatalog($restaurant, $menu);
        $locale = app()->getLocale();
        $seoTitle = $menu->seo_meta['title'][$locale]
            ?? $menu->seo_meta['title']['en']
            ?? ($menu->name[$locale] ?? $menu->name['en'] ?? $restaurant->name).' — '.$restaurant->name;
        $seoDescription = $menu->seo_meta['description'][$locale]
            ?? $menu->seo_meta['description']['en']
            ?? ($restaurant->translations[$locale]['description'] ?? $restaurant->translations['en']['description'] ?? 'Digital menu');

        return [
            'restaurant' => [
                'slug' => $restaurant->slug,
                'name' => $restaurant->name,
                'translations' => $restaurant->translations,
                'logo_path' => $restaurant->logo_path,
                'cover_path' => $restaurant->cover_path,
                'city' => $restaurant->city,
                'address_line' => $restaurant->address_line,
                'phone' => $restaurant->phone,
                'secondary_phone' => $restaurant->secondary_phone,
                'website' => $restaurant->website,
                'currency_code' => $restaurant->currency_code,
                'currency_minor_unit' => $restaurant->currency_minor_unit,
                'default_locale' => $restaurant->default_locale,
                'opening_hours' => $restaurant->opening_hours,
                'metadata' => [
                    'cuisine_type' => $restaurant->metadata['cuisine_type'] ?? null,
                    'instagram_url' => $restaurant->metadata['instagram_url'] ?? null,
                    'facebook_url' => $restaurant->metadata['facebook_url'] ?? null,
                    'maps_url' => $restaurant->metadata['maps_url'] ?? null,
                ],
            ],
            'menu' => [
                'uuid' => $menu->uuid,
                'slug' => $menu->slug,
                'name' => $menu->name,
                'description' => $menu->description,
                'display_mode' => $menu->display_mode,
                'default_locale' => $menu->default_locale ?? $restaurant->default_locale,
                'published_version' => $menu->published_version,
                'published_at' => $menu->published_at?->toIso8601String(),
                'config' => $menu->published_config,
            ],
            'available_menus' => $availableMenus,
            'categories' => $categories,
            'ordering' => [
                'allow_dine_in' => $settings ? (bool) $settings->allow_dine_in : true,
                'allow_takeaway' => $settings ? (bool) $settings->allow_takeaway : true,
                'allow_pickup' => $settings ? (bool) $settings->allow_pickup : true,
                'require_customer_phone' => $settings ? (bool) $settings->require_customer_phone : true,
                'cash_payment_enabled' => $settings ? (bool) $settings->cash_payment_enabled : true,
                'online_payment_enabled' => $settings ? (bool) $settings->online_payment_enabled : false,
                'tax_rate_bps' => (int) ($settings?->tax_rate_bps ?? 0),
                'tax_inclusive' => $settings ? (bool) $settings->tax_inclusive : false,
                'service_charge_bps' => (int) ($settings?->service_charge_bps ?? 0),
            ],
            'seo' => [
                'title' => $seoTitle,
                'description' => $seoDescription,
                'canonical_url' => url("/m/{$restaurant->slug}/{$menu->slug}"),
                'og_image' => ! empty($menu->published_config['branding']['banner_image_path'])
                    ? (str_starts_with($menu->published_config['branding']['banner_image_path'], '/')
                        ? url($menu->published_config['branding']['banner_image_path'])
                        : url('/storage/'.$menu->published_config['branding']['banner_image_path']))
                    : ($restaurant->cover_path
                        ? (str_starts_with($restaurant->cover_path, '/') ? url($restaurant->cover_path) : url('/storage/'.$restaurant->cover_path))
                        : null),
            ],
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function buildVisibleCatalog(Restaurant $restaurant, Menu $menu): array
    {
        $menuCategories = MenuCategory::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('menu_id', $menu->id)
            ->where('is_visible', true)
            ->with(['category' => fn ($q) => $q->withoutGlobalScopes()->where('is_active', true)])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $menuProducts = MenuProduct::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('menu_id', $menu->id)
            ->where('is_visible', true)
            ->with([
                'product' => fn ($q) => $q->withoutGlobalScopes()->with([
                    'images' => fn ($iq) => $iq->withoutGlobalScopes()->orderByDesc('is_primary')->orderBy('sort_order'),
                    'variations' => fn ($vq) => $vq->withoutGlobalScopes()->where('is_available', true)->orderBy('sort_order'),
                    'extras' => fn ($eq) => $eq->withoutGlobalScopes()->where('is_available', true)->orderBy('sort_order'),
                ]),
            ])
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        // Fallback gracefully if a published menu has no custom menu_categories rows yet
        if ($menuCategories->isEmpty()) {
            return Category::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->where('is_active', true)
                ->with([
                    'products' => fn ($pq) => $pq->withoutGlobalScopes()
                        ->orderBy('sort_order')
                        ->with([
                            'images' => fn ($iq) => $iq->withoutGlobalScopes()->orderByDesc('is_primary')->orderBy('sort_order'),
                            'variations' => fn ($vq) => $vq->withoutGlobalScopes()->where('is_available', true)->orderBy('sort_order'),
                            'extras' => fn ($eq) => $eq->withoutGlobalScopes()->where('is_available', true)->orderBy('sort_order'),
                        ]),
                ])
                ->orderBy('sort_order')
                ->get()
                ->map(fn (Category $cat) => $this->transformCategory($cat, $cat->products->map(fn (Product $p) => $this->transformProduct($p, (bool) $p->is_featured))->all()))
                ->all();
        }

        $productsByCategory = [];
        foreach ($menuProducts as $mp) {
            if ($mp->product === null) {
                continue;
            }
            $productsByCategory[$mp->category_id][] = $this->transformProduct($mp->product, $mp->is_featured);
        }

        $result = [];
        foreach ($menuCategories as $mc) {
            if ($mc->category === null) {
                continue;
            }
            $items = $productsByCategory[$mc->category_id] ?? [];
            $result[] = $this->transformCategory($mc->category, $items);
        }

        return $result;
    }

    private function transformCategory(Category $category, array $products): array
    {
        return [
            'id' => $category->id,
            'name' => $category->name,
            'description' => $category->description,
            'image_path' => $category->image_path,
            'products' => $products,
        ];
    }

    private function transformProduct(Product $product, bool $featuredInMenu): array
    {
        return [
            'uuid' => $product->uuid,
            'name' => $product->name,
            'description' => $product->description,
            'base_price_minor' => $product->base_price_minor,
            'compare_at_price_minor' => $product->compare_at_price_minor,
            'prep_time_minutes' => $product->prep_time_minutes,
            'calories' => $product->calories,
            'allergens' => $product->allergens ?? [],
            'tags' => $product->tags ?? [],
            'model_3d_path' => $product->model_3d_path,
            'model_3d_poster_path' => $product->model_3d_poster_path,
            'model_3d_config' => $product->model_3d_config,
            'is_available' => (bool) $product->is_available,
            'is_featured' => $featuredInMenu,
            'images' => $product->images->map(fn ($img) => [
                'path' => $img->path,
                'alt_text' => $img->alt_text,
                'is_primary' => (bool) $img->is_primary,
            ])->values(),
            'variations' => $product->variations->map(fn ($v) => [
                'id' => $v->id,
                'name' => $v->name,
                'pricing_mode' => $v->pricing_mode,
                'price_minor' => $v->price_minor,
                'price_delta_minor' => $v->price_delta_minor,
                'is_default' => (bool) $v->is_default,
            ])->values(),
            'extras' => $product->extras->map(fn ($e) => [
                'id' => $e->id,
                'extra_group_name' => $e->extra_group_name,
                'name' => $e->name,
                'price_minor' => $e->price_minor,
                'max_quantity' => $e->max_quantity,
            ])->values(),
        ];
    }

    private function isScheduleCurrentlyVisible(?array $schedule, string $timezone): bool
    {
        if (empty($schedule) || empty($schedule['enabled'])) {
            return true;
        }

        $now = CarbonImmutable::now($timezone ?: 'UTC');
        $dayName = strtolower($now->englishDayOfWeek);

        if (! empty($schedule['days']) && is_array($schedule['days']) && ! in_array($dayName, $schedule['days'], true)) {
            return false;
        }

        if (! empty($schedule['start']) && ! empty($schedule['end'])) {
            $currentTime = $now->format('H:i');

            return $currentTime >= $schedule['start'] && $currentTime <= $schedule['end'];
        }

        return true;
    }
}
