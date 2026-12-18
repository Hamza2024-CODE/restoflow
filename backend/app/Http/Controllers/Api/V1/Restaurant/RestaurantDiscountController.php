<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\Discount;
use App\Services\SecurityAuditService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RestaurantDiscountController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly SecurityAuditService $audit,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Discount::class);
        $perPage = max(1, min(100, (int) $request->query('per_page', 25)));

        return response()->json(
            Discount::query()->latest('id')->paginate($perPage)
        );
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create', Discount::class);
        $restaurantId = $this->tenantContext->restaurantId();

        $validated = $request->validate([
            'code' => [
                'nullable',
                'string',
                'max:64',
                Rule::unique('discounts', 'code')->where('restaurant_id', $restaurantId),
            ],
            'name' => ['required', 'array'],
            'name.en' => ['required', 'string', 'min:2', 'max:120'],
            'name.fr' => ['nullable', 'string', 'max:120'],
            'name.ar' => ['nullable', 'string', 'max:120'],
            'discount_type' => ['required', Rule::in(['percentage_bps', 'fixed_minor'])],
            'value' => ['required', 'integer', 'min:1'],
            'min_order_minor' => ['sometimes', 'integer', 'min:0'],
            'max_discount_minor' => ['nullable', 'integer', 'min:1'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (! empty($validated['code'])) {
            $validated['code'] = strtoupper(trim($validated['code']));
        }

        $discount = Discount::create([
            ...$validated,
            'restaurant_id' => $restaurantId,
        ]);

        $this->audit->recordAudit(
            'discount.created',
            'restaurant_user',
            $request->user(),
            $restaurantId,
            Discount::class,
            $discount->id,
            null,
            ['code' => $discount->code, 'discount_type' => $discount->discount_type],
            $request
        );

        return response()->json(['message' => 'Discount created.', 'data' => $discount], 201);
    }

    public function update(Discount $discount, Request $request): JsonResponse
    {
        Gate::authorize('update', $discount);

        $validated = $request->validate([
            'name' => ['sometimes', 'array'],
            'discount_type' => ['sometimes', Rule::in(['percentage_bps', 'fixed_minor'])],
            'value' => ['sometimes', 'integer', 'min:1'],
            'min_order_minor' => ['sometimes', 'integer', 'min:0'],
            'max_discount_minor' => ['nullable', 'integer', 'min:1'],
            'usage_limit' => ['nullable', 'integer', 'min:1'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $old = $discount->only(array_keys($validated));
        $discount->update($validated);

        $this->audit->recordAudit(
            'discount.updated',
            'restaurant_user',
            $request->user(),
            $this->tenantContext->restaurantId(),
            Discount::class,
            $discount->id,
            $old,
            $validated,
            $request
        );

        return response()->json(['message' => 'Discount updated.', 'data' => $discount->fresh()]);
    }

    public function destroy(Discount $discount, Request $request): JsonResponse
    {
        Gate::authorize('delete', $discount);
        $discount->delete();

        $this->audit->recordAudit(
            'discount.deleted',
            'restaurant_user',
            $request->user(),
            $this->tenantContext->restaurantId(),
            Discount::class,
            $discount->id,
            null,
            null,
            $request
        );

        return response()->json(['message' => 'Discount deleted.']);
    }
}
