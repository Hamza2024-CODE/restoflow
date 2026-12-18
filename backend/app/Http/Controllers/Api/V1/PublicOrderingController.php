<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\PublicOrderRequest;
use App\Models\Order;
use App\Services\OrderCalculationService;
use App\Services\OrderLifecycleService;
use App\Services\QrCodeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PublicOrderingController extends Controller
{
    public function __construct(
        private readonly QrCodeService $qrService,
        private readonly OrderCalculationService $orderCalc,
        private readonly OrderLifecycleService $lifecycle,
    ) {}

    public function resolveQr(string $token, Request $request): JsonResponse
    {
        $payload = $this->qrService->resolvePublicToken($token, $request);
        if ($payload === null) {
            return response()->json(['message' => 'QR code is invalid, revoked, or unavailable.'], 404);
        }

        return response()->json(['data' => $payload]);
    }

    public function previewTotals(PublicOrderRequest $request): JsonResponse
    {
        $pricing = $this->orderCalc->previewTotals($request->validated());

        return response()->json([
            'data' => [
                'currency_code' => $pricing['currency_code'],
                'currency_minor_unit' => $pricing['currency_minor_unit'],
                'subtotal_minor' => $pricing['subtotal_minor'],
                'discount_minor' => $pricing['discount_minor'],
                'tax_minor' => $pricing['tax_minor'],
                'tax_inclusive' => $pricing['tax_inclusive'],
                'service_charge_minor' => $pricing['service_charge_minor'],
                'total_minor' => $pricing['total_minor'],
                'estimated_prep_minutes' => $pricing['estimated_prep_minutes'],
            ],
        ]);
    }

    public function store(PublicOrderRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $idempotencyKey = $request->header('Idempotency-Key') ?: ($validated['idempotency_key'] ?? null);
        $result = $this->orderCalc->placePublicOrder($validated, is_string($idempotencyKey) ? $idempotencyKey : null);

        return response()->json([
            'message' => $result['idempotent_replay'] ? 'Existing order returned safely.' : 'Order submitted successfully.',
            'idempotent_replay' => $result['idempotent_replay'],
            'data' => $this->transformPublicOrder($result['order']),
        ], $result['idempotent_replay'] ? 200 : 201);
    }

    public function track(string $trackingToken): JsonResponse
    {
        if (! preg_match('/^[a-f0-9]{64}$/i', $trackingToken)) {
            return response()->json(['message' => 'Tracked order not found.'], 404);
        }

        $order = Order::withoutGlobalScopes()
            ->with(['items', 'statusHistory', 'table', 'restaurant'])
            ->where('tracking_token', $trackingToken)
            ->first();

        if (! $order) {
            return response()->json(['message' => 'Tracked order not found.'], 404);
        }

        return response()->json(['data' => $this->transformPublicOrder($order)]);
    }

    public function cancel(string $trackingToken, Request $request): JsonResponse
    {
        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:250'],
        ]);

        $order = $this->lifecycle->cancelByGuest($trackingToken, $validated['reason'] ?? null);
        if (! $order) {
            return response()->json(['message' => 'Tracked order not found.'], 404);
        }

        return response()->json([
            'message' => 'Order cancelled.',
            'data' => $this->transformPublicOrder($order),
        ]);
    }

    /**
     * Strips all internal numeric IDs and sensitive PII from guest-facing order responses.
     *
     * @return array<string, mixed>
     */
    private function transformPublicOrder(Order $order): array
    {
        $restaurant = $order->restaurant;

        return [
            'uuid' => $order->uuid,
            'order_number' => $order->order_number,
            'tracking_token' => $order->tracking_token,
            'tracking_url' => url('/track/'.$order->tracking_token),
            'order_type' => $order->order_type->value,
            'status' => $order->status->value,
            'customer_name' => $order->customer_name,
            'customer_phone_masked' => $this->maskPhone($order->customer_phone),
            'table_label' => $order->table_label_snapshot,
            'currency_code' => $order->currency_code,
            'currency_minor_unit' => $restaurant?->currency_minor_unit ?? 2,
            'subtotal_minor' => $order->subtotal_minor,
            'discount_minor' => $order->discount_minor,
            'tax_minor' => $order->tax_minor,
            'service_charge_minor' => $order->service_charge_minor,
            'total_minor' => $order->total_minor,
            'payment_method' => $order->payment_method,
            'payment_status' => $order->payment_status->value,
            'estimated_prep_minutes' => $order->estimated_prep_minutes,
            'rejection_reason' => $order->rejection_reason,
            'locale' => $order->locale,
            'created_at' => $order->created_at?->toIso8601String(),
            'can_customer_cancel' => $order->status->value === 'pending',
            'restaurant' => $restaurant ? [
                'slug' => $restaurant->slug,
                'name' => $restaurant->name,
                'translations' => $restaurant->translations,
                'phone' => $restaurant->phone,
                'city' => $restaurant->city,
                'address_line' => $restaurant->address_line,
            ] : null,
            'items' => $order->items->map(fn ($item) => [
                'product_name' => $item->product_name_snapshot,
                'variation_name' => $item->variation_name_snapshot,
                'unit_price_minor' => $item->unit_price_minor,
                'extras_unit_minor' => $item->extras_unit_minor,
                'quantity' => $item->quantity,
                'line_total_minor' => $item->line_total_minor,
                'extras' => $item->extras_snapshot ?? [],
                'notes' => $item->notes,
            ])->values(),
            'status_history' => $order->statusHistory->map(fn ($h) => [
                'from_status' => $h->from_status,
                'to_status' => $h->to_status,
                'actor_type' => $h->actor_type,
                'note' => $h->note,
                'changed_at' => $h->changed_at?->toIso8601String(),
            ])->values(),
        ];
    }

    private function maskPhone(?string $phone): ?string
    {
        if (! $phone) {
            return null;
        }
        $clean = trim($phone);
        $len = strlen($clean);
        if ($len <= 4) {
            return str_repeat('*', $len);
        }

        return str_repeat('*', $len - 2).substr($clean, -2);
    }
}
