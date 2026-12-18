<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Enums\SupportedLocale;
use App\Http\Controllers\Controller;
use App\Services\RestaurantManagementService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RestaurantDashboardController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly RestaurantManagementService $service,
    ) {}

    public function dashboard(): JsonResponse
    {
        $restaurant = $this->tenantContext->restaurant();

        return response()->json($this->service->dashboard($restaurant));
    }

    public function profile(): JsonResponse
    {
        $restaurant = $this->tenantContext->restaurant();

        return response()->json([
            'data' => $restaurant->load('settings'),
        ]);
    }

    public function updateProfile(Request $request): JsonResponse
    {
        $restaurant = $this->tenantContext->restaurant();
        Gate::authorize('update', $restaurant);

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'min:2', 'max:160'],
            'legal_name' => ['nullable', 'string', 'max:191'],
            'translations' => ['sometimes', 'array'],
            'email' => ['sometimes', 'email:rfc', 'max:191'],
            'phone' => ['sometimes', 'string', 'min:7', 'max:32'],
            'secondary_phone' => ['nullable', 'string', 'max:32'],
            'website' => ['nullable', 'url', 'max:255'],
            'address_line' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:100'],
            'state_province' => ['nullable', 'string', 'max:100'],
            'postal_code' => ['nullable', 'string', 'max:32'],
            'country_code' => ['sometimes', 'string', 'size:2'],
            'commercial_register_number' => ['nullable', 'string', 'max:100'],
            'tax_id_number' => ['nullable', 'string', 'max:100'],
            'currency_code' => ['sometimes', 'string', 'size:3'],
            'default_locale' => ['sometimes', Rule::in(SupportedLocale::values())],
            'timezone' => ['sometimes', 'timezone:all'],
            'opening_hours' => ['sometimes', 'array'],
            'metadata' => ['sometimes', 'array'],
            'metadata.cuisine_type' => ['nullable', 'string', 'max:120'],
            'metadata.instagram_url' => ['nullable', 'url', 'max:255'],
            'metadata.facebook_url' => ['nullable', 'url', 'max:255'],
            'metadata.maps_url' => ['nullable', 'url', 'max:255'],
        ]);

        if (array_key_exists('metadata', $validated) && is_array($restaurant->metadata)) {
            $validated['metadata'] = array_merge($restaurant->metadata, $validated['metadata']);
        }

        $updated = $this->service->updateProfile($restaurant, $validated, $request->user(), $request);

        return response()->json(['message' => 'Restaurant profile updated.', 'data' => $updated]);
    }

    public function uploadBrandingMedia(Request $request): JsonResponse
    {
        $restaurant = $this->tenantContext->restaurant();
        Gate::authorize('update', $restaurant);

        $validated = $request->validate([
            'type' => ['required', Rule::in(['logo', 'cover'])],
            'file' => ['required', 'file', 'max:4096'],
        ]);

        $updated = $this->service->uploadBrandingMedia(
            $restaurant,
            $request->file('file'),
            $validated['type'],
            $request->user(),
            $request
        );

        return response()->json(['message' => 'Branding image uploaded.', 'data' => $updated]);
    }

    public function settings(): JsonResponse
    {
        $restaurant = $this->tenantContext->restaurant();
        $settings = $restaurant->settings()->firstOrCreate(['restaurant_id' => $restaurant->id]);

        return response()->json(['data' => $settings]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $restaurant = $this->tenantContext->restaurant();
        Gate::authorize('manageSettings', $restaurant);

        $validated = $request->validate([
            'tax_rate_bps' => ['sometimes', 'integer', 'min:0', 'max:5000'],
            'tax_inclusive' => ['sometimes', 'boolean'],
            'service_charge_bps' => ['sometimes', 'integer', 'min:0', 'max:3000'],
            'order_prefix' => ['sometimes', 'string', 'min:2', 'max:12', 'alpha_num'],
            'auto_accept_orders' => ['sometimes', 'boolean'],
            'allow_dine_in' => ['sometimes', 'boolean'],
            'allow_takeaway' => ['sometimes', 'boolean'],
            'allow_pickup' => ['sometimes', 'boolean'],
            'require_customer_phone' => ['sometimes', 'boolean'],
            'kds_sound_enabled' => ['sometimes', 'boolean'],
            'kds_sound_profile' => ['sometimes', 'string', 'max:40'],
            'kds_auto_refresh_seconds' => ['sometimes', 'integer', 'min:2', 'max:60'],
            'printer_paper_width_mm' => ['sometimes', 'integer', Rule::in([58, 80])],
            'supported_locales' => ['sometimes', 'array', 'min:1'],
            'supported_locales.*' => [Rule::in(SupportedLocale::values())],
            'invoice_footer_text' => ['nullable', 'array'],
            'online_payment_enabled' => ['sometimes', 'boolean'],
            'cash_payment_enabled' => ['sometimes', 'boolean'],
            'pos_require_open_register' => ['sometimes', 'boolean'],
            'pos_allow_partial_payment' => ['sometimes', 'boolean'],
            'pos_allow_takeaway_anonymous' => ['sometimes', 'boolean'],
            'pos_refund_requires_approval' => ['sometimes', 'boolean'],
            'pos_max_cashier_discount_bps' => ['sometimes', 'integer', 'min:0', 'max:10000'],
            'legal_entity_form' => ['nullable', 'string', 'max:40'],
            'statistical_id_nis' => ['nullable', 'string', 'max:64'],
            'tax_article_number' => ['nullable', 'string', 'max:64'],
            'share_capital_text' => ['nullable', 'string', 'max:120'],
            'tax_regime' => ['sometimes', 'string', Rule::in(['tva_standard', 'ifu_flat', 'exempt', 'vat_standard'])],
            'invoice_prefix' => ['sometimes', 'string', 'min:2', 'max:16', 'regex:/^[A-Za-z0-9_-]+$/'],
            'credit_note_prefix' => ['sometimes', 'string', 'min:2', 'max:16', 'regex:/^[A-Za-z0-9_-]+$/'],
            'invoice_number_format' => ['sometimes', 'string', 'min:5', 'max:64'],
            'legal_footer_note' => ['nullable', 'array'],
        ]);

        $updated = $this->service->updateSettings($restaurant, $validated, $request->user(), $request);

        return response()->json(['message' => 'Restaurant settings updated.', 'data' => $updated]);
    }
}
