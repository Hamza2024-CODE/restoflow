<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\PosRefund;
use App\Services\PosRefundService;
use App\Services\PosReportService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class PosRefundAndReportController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly PosRefundService $refunds,
        private readonly PosReportService $reports,
    ) {}

    public function index(): JsonResponse
    {
        Gate::authorize('viewAny', PosRefund::class);

        $list = PosRefund::query()
            ->with(['order:id,uuid,order_number,currency_code', 'payment:id,uuid,method', 'requester:id,name', 'approver:id,name'])
            ->latest('id')
            ->limit(100)
            ->get();

        return response()->json(['data' => $list]);
    }

    public function store(Order $order, Request $request): JsonResponse
    {
        Gate::authorize('create', PosRefund::class);

        $restaurant = $this->tenantContext->restaurant();
        if ((int) $order->restaurant_id !== (int) $restaurant->id) {
            abort(404);
        }

        $validated = $request->validate([
            'refund_type' => ['required', Rule::in(['full', 'partial', 'item'])],
            'amount_minor' => ['nullable', 'integer', 'min:1'],
            'payment_uuid' => ['nullable', 'string', 'max:64'],
            'payment_method' => ['nullable', Rule::in(['cash', 'manual_card', 'manual_other'])],
            'register_session_uuid' => ['nullable', 'string', 'max:64'],
            'allow_any_open_session' => ['sometimes', 'boolean'],
            'reason' => ['required', 'string', 'min:3', 'max:480'],
            'items' => ['nullable', 'array'],
            'items.*.order_item_id' => ['required', 'integer'],
            'items.*.quantity' => ['required', 'integer', 'min:1'],
        ]);

        $idempotencyKey = $request->header('Idempotency-Key') ?: ($request->input('idempotency_key') ? (string) $request->input('idempotency_key') : null);

        $result = $this->refunds->createRefund(
            $order,
            $validated,
            $request->user(),
            $idempotencyKey,
            $request
        );

        return response()->json([
            'message' => $result['refund']->status === 'completed' ? 'Refund settled and recorded in ledger.' : 'Refund request submitted for manager approval.',
            'idempotent_replay' => $result['idempotent_replay'],
            'data' => $result['refund'],
        ], $result['idempotent_replay'] ? 200 : 201);
    }

    public function approve(PosRefund $refund, Request $request): JsonResponse
    {
        Gate::authorize('approve', $refund);

        $validated = $request->validate([
            'register_session_uuid' => ['nullable', 'string', 'max:64'],
        ]);

        $updated = $this->refunds->approveRefund(
            $refund,
            $request->user(),
            $validated['register_session_uuid'] ?? null,
            $request
        );

        return response()->json([
            'message' => 'Refund approved and compensated in ledger.',
            'data' => $updated,
        ]);
    }

    public function dailyReport(Request $request): JsonResponse
    {
        Gate::authorize('viewPosReports', Order::class);

        $validated = $request->validate([
            'date' => ['nullable', 'date_format:Y-m-d'],
        ]);

        return response()->json([
            'data' => $this->reports->dailySummary(
                $this->tenantContext->restaurant(),
                $validated['date'] ?? null
            ),
        ]);
    }
}
