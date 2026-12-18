<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\RestaurantStatus;
use App\Models\Category;
use App\Models\Menu;
use App\Models\Order;
use App\Models\Product;
use App\Models\QrCode;
use App\Models\Restaurant;
use App\Models\SignageScreen;
use App\Models\SignageSlide;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Large Display & Digital Signage Service (Phase 10).
 * Manages multi-screen 1080p/1440p/4K TV menu boards, playlists, and unguessable public display tokens.
 */
class SignageService
{
    public function __construct(
        private readonly SecurityAuditService $audit,
    ) {}

    public function listScreens(Restaurant $restaurant)
    {
        return SignageScreen::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->with(['menu:id,uuid,name,slug', 'slides' => fn ($q) => $q->orderBy('sort_order')])
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function createScreen(Restaurant $restaurant, array $data, User $actor, ?Request $request = null): SignageScreen
    {
        if (! empty($data['menu_id'])) {
            $owned = Menu::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->where('id', (int) $data['menu_id'])
                ->exists();
            if (! $owned) {
                throw ValidationException::withMessages(['menu_id' => ['Selected menu does not belong to this restaurant.']]);
            }
        }

        return DB::transaction(function () use ($restaurant, $data, $actor, $request): SignageScreen {
            $screen = SignageScreen::withoutGlobalScopes()->create([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restaurant->id,
                'menu_id' => ! empty($data['menu_id']) ? (int) $data['menu_id'] : null,
                'name' => trim((string) $data['name']),
                'code' => mb_strtoupper(trim((string) $data['code'])),
                'public_token' => $this->generateToken(),
                'resolution_preset' => $data['resolution_preset'] ?? '1920x1080',
                'orientation' => $data['orientation'] ?? 'landscape',
                'theme_preset' => $data['theme_preset'] ?? 'dark_bistro',
                'locale' => $data['locale'] ?? ($restaurant->default_locale ?: 'en'),
                'slide_duration_seconds' => (int) ($data['slide_duration_seconds'] ?? 8),
                'transition_style' => $data['transition_style'] ?? 'fade',
                'refresh_interval_seconds' => (int) ($data['refresh_interval_seconds'] ?? 30),
                'is_active' => (bool) ($data['is_active'] ?? true),
                'show_prices' => (bool) ($data['show_prices'] ?? true),
                'show_qr_order_callout' => (bool) ($data['show_qr_order_callout'] ?? true),
                'show_kitchen_ready_strip' => (bool) ($data['show_kitchen_ready_strip'] ?? false),
            ]);

            $this->audit->recordAudit(
                'signage.screen_created',
                'restaurant_user',
                $actor,
                $restaurant->id,
                SignageScreen::class,
                $screen->id,
                null,
                ['code' => $screen->code, 'resolution' => $screen->resolution_preset],
                $request
            );

            return $screen->fresh(['menu:id,uuid,name,slug', 'slides']);
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function updateScreen(SignageScreen $screen, array $data, User $actor, ?Request $request = null): SignageScreen
    {
        if (! empty($data['menu_id'])) {
            $owned = Menu::withoutGlobalScopes()
                ->where('restaurant_id', $screen->restaurant_id)
                ->where('id', (int) $data['menu_id'])
                ->exists();
            if (! $owned) {
                throw ValidationException::withMessages(['menu_id' => ['Selected menu does not belong to this restaurant.']]);
            }
        }

        $allowed = array_intersect_key($data, array_flip([
            'name', 'menu_id', 'resolution_preset', 'orientation', 'theme_preset', 'locale',
            'slide_duration_seconds', 'transition_style', 'refresh_interval_seconds',
            'is_active', 'show_prices', 'show_qr_order_callout', 'show_kitchen_ready_strip',
        ]));

        $screen->forceFill($allowed)->save();

        $this->audit->recordAudit(
            'signage.screen_updated',
            'restaurant_user',
            $actor,
            $screen->restaurant_id,
            SignageScreen::class,
            $screen->id,
            null,
            $allowed,
            $request
        );

        return $screen->fresh(['menu:id,uuid,name,slug', 'slides']);
    }

    public function rotateToken(SignageScreen $screen, User $actor, ?Request $request = null): SignageScreen
    {
        $screen->forceFill(['public_token' => $this->generateToken()])->save();

        $this->audit->recordAudit(
            'signage.token_rotated',
            'restaurant_user',
            $actor,
            $screen->restaurant_id,
            SignageScreen::class,
            $screen->id,
            null,
            ['rotated_at' => now()->toIso8601String()],
            $request
        );

        return $screen->fresh(['menu:id,uuid,name,slug', 'slides']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function addSlide(SignageScreen $screen, array $data): SignageSlide
    {
        if (! empty($data['category_id'])) {
            $owned = Category::withoutGlobalScopes()
                ->where('restaurant_id', $screen->restaurant_id)
                ->where('id', (int) $data['category_id'])
                ->exists();
            if (! $owned) {
                throw ValidationException::withMessages(['category_id' => ['Selected category does not belong to this restaurant.']]);
            }
        }

        $productIds = [];
        if (! empty($data['product_ids']) && is_array($data['product_ids'])) {
            $productIds = Product::withoutGlobalScopes()
                ->where('restaurant_id', $screen->restaurant_id)
                ->whereIn('id', array_map('intval', $data['product_ids']))
                ->pluck('id')
                ->all();
        }

        $nextOrder = ((int) $screen->slides()->max('sort_order')) + 1;

        return SignageSlide::withoutGlobalScopes()->create([
            'uuid' => (string) Str::uuid(),
            'restaurant_id' => $screen->restaurant_id,
            'signage_screen_id' => $screen->id,
            'category_id' => ! empty($data['category_id']) ? (int) $data['category_id'] : null,
            'slide_type' => $data['slide_type'] ?? 'featured_menu',
            'title' => $data['title'],
            'subtitle' => $data['subtitle'] ?? null,
            'badge_text' => $data['badge_text'] ?? null,
            'product_ids' => $productIds,
            'image_url' => $data['image_url'] ?? null,
            'duration_seconds' => (int) ($data['duration_seconds'] ?? $screen->slide_duration_seconds ?? 8),
            'sort_order' => (int) ($data['sort_order'] ?? $nextOrder),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ]);
    }

    /**
     * Resolve safe public display payload for a TV signage screen without exposing private restaurant/customer PII.
     *
     * @return array<string, mixed>|null
     */
    public function resolvePublicScreen(string $publicToken): ?array
    {
        $screen = SignageScreen::withoutGlobalScopes()
            ->where('public_token', $publicToken)
            ->where('is_active', true)
            ->with(['slides' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
            ->first();

        if (! $screen) {
            return null;
        }

        $restaurant = Restaurant::query()
            ->where('id', $screen->restaurant_id)
            ->where('status', RestaurantStatus::ACTIVE->value)
            ->first();

        if (! $restaurant) {
            return null;
        }

        $screen->forceFill(['last_ping_at' => now()])->saveQuietly();

        $categories = Category::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->with([
                'products' => fn ($q) => $q->where('is_available', true)->orderBy('sort_order'),
                'products.images' => fn ($q) => $q->orderByDesc('is_primary'),
            ])
            ->get()
            ->map(fn (Category $cat) => [
                'id' => $cat->id,
                'name' => $cat->name,
                'products' => $cat->products->map(fn (Product $p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                    'description' => $p->description,
                    'base_price_minor' => (int) $p->base_price_minor,
                    'is_featured' => (bool) $p->is_featured,
                    'prep_time_minutes' => $p->prep_time_minutes,
                    'image_url' => $p->images->first()?->storage_path
                        ? '/storage/'.$p->images->first()->storage_path
                        : '/images/dish-lamb-platter.png',
                ])->values()->all(),
            ])->values()->all();

        $readyQueue = [];
        if ($screen->show_kitchen_ready_strip) {
            $readyQueue = Order::withoutGlobalScopes()
                ->where('restaurant_id', $restaurant->id)
                ->whereIn('status', [OrderStatus::PREPARING->value, OrderStatus::READY->value])
                ->orderByDesc('id')
                ->limit(12)
                ->get(['order_number', 'status', 'order_type'])
                ->map(fn ($o) => [
                    'order_number' => $o->order_number,
                    'status' => $o->status?->value ?? (string) $o->status,
                    'order_type' => $o->order_type?->value ?? (string) $o->order_type,
                ])->all();
        }

        $primaryQr = QrCode::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->where('is_active', true)
            ->orderBy('id')
            ->first();

        return [
            'screen' => [
                'uuid' => $screen->uuid,
                'name' => $screen->name,
                'code' => $screen->code,
                'resolution_preset' => $screen->resolution_preset,
                'orientation' => $screen->orientation,
                'theme_preset' => $screen->theme_preset,
                'locale' => $screen->locale ?: $restaurant->default_locale,
                'slide_duration_seconds' => $screen->slide_duration_seconds,
                'transition_style' => $screen->transition_style,
                'refresh_interval_seconds' => $screen->refresh_interval_seconds,
                'show_prices' => $screen->show_prices,
                'show_qr_order_callout' => $screen->show_qr_order_callout,
                'show_kitchen_ready_strip' => $screen->show_kitchen_ready_strip,
            ],
            'restaurant' => [
                'name' => $restaurant->name,
                'translations' => $restaurant->translations,
                'currency_code' => $restaurant->currency_code,
                'currency_minor_unit' => $restaurant->currency_minor_unit,
                'default_locale' => $restaurant->default_locale,
                'qr_path' => $primaryQr ? '/q/'.$primaryQr->token : '/m/'.$restaurant->slug,
            ],
            'categories' => $categories,
            'slides' => $screen->slides->map(fn (SignageSlide $s) => [
                'uuid' => $s->uuid,
                'slide_type' => $s->slide_type,
                'title' => $s->title,
                'subtitle' => $s->subtitle,
                'badge_text' => $s->badge_text,
                'category_id' => $s->category_id,
                'product_ids' => $s->product_ids ?? [],
                'image_url' => $s->image_url ?: '/images/signage-tv-preview.png',
                'duration_seconds' => $s->duration_seconds,
            ])->values()->all(),
            'kitchen_queue' => $readyQueue,
            'server_time' => now()->toIso8601String(),
        ];
    }

    private function generateToken(): string
    {
        return 'tv_'.Str::lower(Str::random(40));
    }
}
