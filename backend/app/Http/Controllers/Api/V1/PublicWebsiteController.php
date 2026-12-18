<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\Api\V1\PlanResource;
use App\Models\ContactInquiry;
use App\Models\Plan;
use App\Models\Restaurant;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicWebsiteController extends Controller
{
    public function plans(): JsonResponse
    {
        $plans = Plan::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return response()->json([
            'data' => PlanResource::collection($plans),
        ]);
    }

    public function demos(): JsonResponse
    {
        $restaurants = Restaurant::query()
            ->where('status', 'active')
            ->with([
                'categories' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order'),
                'categories.products' => fn ($q) => $q->where('is_available', true)->orderBy('sort_order'),
                'categories.products.images' => fn ($q) => $q->orderByDesc('is_primary')->orderBy('sort_order'),
                'categories.products.variations' => fn ($q) => $q->where('is_available', true)->orderBy('sort_order'),
                'categories.products.extras' => fn ($q) => $q->where('is_available', true)->orderBy('sort_order'),
                'menus' => fn ($q) => $q->where('is_active', true),
            ])
            ->limit(4)
            ->get()
            ->map(function (Restaurant $restaurant) {
                return [
                    'id' => $restaurant->id,
                    'uuid' => $restaurant->uuid,
                    'slug' => $restaurant->slug,
                    'name' => $restaurant->name,
                    'translations' => $restaurant->translations,
                    'cover_path' => $restaurant->cover_path,
                    'logo_path' => $restaurant->logo_path,
                    'address_line' => $restaurant->address_line,
                    'city' => $restaurant->city,
                    'phone' => $restaurant->phone,
                    'secondary_phone' => $restaurant->secondary_phone,
                    'currency_code' => $restaurant->currency_code,
                    'default_locale' => $restaurant->default_locale,
                    'opening_hours' => $restaurant->opening_hours,
                    'metadata' => [
                        'cuisine_type' => $restaurant->metadata['cuisine_type'] ?? null,
                        'instagram_url' => $restaurant->metadata['instagram_url'] ?? null,
                        'facebook_url' => $restaurant->metadata['facebook_url'] ?? null,
                        'maps_url' => $restaurant->metadata['maps_url'] ?? null,
                    ],
                    'categories' => $restaurant->categories->map(fn ($cat) => [
                        'id' => $cat->id,
                        'name' => $cat->name,
                        'description' => $cat->description,
                        'products' => $cat->products->map(fn ($prod) => [
                            'id' => $prod->id,
                            'uuid' => $prod->uuid,
                            'name' => $prod->name,
                            'description' => $prod->description,
                            'base_price_minor' => $prod->base_price_minor,
                            'prep_time_minutes' => $prod->prep_time_minutes,
                            'calories' => $prod->calories,
                            'tags' => $prod->tags ?? [],
                            'model_3d_path' => $prod->model_3d_path,
                            'model_3d_config' => $prod->model_3d_config,
                            'is_featured' => $prod->is_featured,
                            'images' => $prod->images->map(fn ($img) => [
                                'path' => $img->path,
                                'is_primary' => (bool) $img->is_primary,
                            ]),
                            'variations' => $prod->variations->map(fn ($v) => [
                                'id' => $v->id,
                                'name' => $v->name,
                                'price_minor' => $v->price_minor,
                            ]),
                            'extras' => $prod->extras->map(fn ($e) => [
                                'id' => $e->id,
                                'name' => $e->name,
                                'price_minor' => $e->price_minor,
                            ]),
                        ]),
                    ]),
                ];
            });

        return response()->json(['data' => $restaurants]);
    }

    public function contact(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:160'],
            'email' => ['required', 'string', 'email:rfc', 'max:191'],
            'phone' => ['nullable', 'string', 'max:32'],
            'restaurant_name' => ['nullable', 'string', 'max:160'],
            'subject' => ['required', 'string', 'min:3', 'max:191'],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
        ]);

        $inquiry = ContactInquiry::create([
            ...$validated,
            'locale' => app()->getLocale(),
            'status' => 'new',
            'ip_address' => $request->ip(),
        ]);

        return response()->json([
            'message' => 'Your message has been received. Our onboarding team will respond shortly.',
            'inquiry_uuid' => $inquiry->uuid,
        ], 201);
    }
}
