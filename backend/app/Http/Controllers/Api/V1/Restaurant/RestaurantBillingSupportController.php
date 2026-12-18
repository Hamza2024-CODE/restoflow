<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\Plan;
use App\Models\SubscriptionPayment;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Services\PlanQuotaService;
use App\Services\RestaurantManagementService;
use App\Services\SecurityAuditService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RestaurantBillingSupportController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly RestaurantManagementService $service,
        private readonly PlanQuotaService $quotas,
        private readonly SecurityAuditService $audit,
    ) {}

    public function subscription(): JsonResponse
    {
        $restaurant = $this->tenantContext->restaurant();

        $subscriptions = $restaurant->subscriptions()
            ->with('plan')
            ->latest('id')
            ->get();

        $payments = SubscriptionPayment::query()
            ->where('restaurant_id', $restaurant->id)
            ->with('subscription.plan:id,code,name')
            ->latest('id')
            ->get();

        return response()->json([
            'subscriptions' => $subscriptions,
            'payments' => $payments,
            'plans' => Plan::query()->where('is_active', true)->orderBy('sort_order')->get(),
            'quotas' => [
                'limits' => $this->quotas->resolveLimits($restaurant),
                'usage' => $this->quotas->currentUsage($restaurant),
            ],
        ]);
    }

    public function submitPayment(Request $request): JsonResponse
    {
        $restaurant = $this->tenantContext->restaurant();

        $validated = $request->validate([
            'subscription_id' => ['required', 'integer'],
            'amount_minor' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', Rule::in(['manual_transfer', 'cash', 'ccp_baridimob'])],
            'reference_number' => ['required', 'string', 'min:3', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $payment = $this->service->submitSubscriptionPayment($restaurant, $validated, $request->user(), $request);

        return response()->json([
            'message' => 'Payment proof submitted for developer verification.',
            'data' => $payment,
        ], 201);
    }

    public function tickets(): JsonResponse
    {
        Gate::authorize('viewAny', SupportTicket::class);
        $restaurant = $this->tenantContext->restaurant();

        $tickets = SupportTicket::query()
            ->where('restaurant_id', $restaurant->id)
            ->with(['messages' => fn ($q) => $q->where('is_internal_note', false)->with('sender:id,name,email,account_scope')])
            ->latest('id')
            ->get();

        return response()->json(['data' => $tickets]);
    }

    public function storeTicket(Request $request): JsonResponse
    {
        Gate::authorize('create', SupportTicket::class);
        $restaurant = $this->tenantContext->restaurant();

        $validated = $request->validate([
            'subject' => ['required', 'string', 'min:4', 'max:191'],
            'category' => ['sometimes', Rule::in(['billing', 'technical', 'onboarding', 'account', 'other'])],
            'priority' => ['sometimes', Rule::in(['low', 'medium', 'high', 'urgent'])],
            'message' => ['required', 'string', 'min:10', 'max:3000'],
        ]);

        $ticket = $this->service->createSupportTicket($restaurant, $validated, $request->user(), $request);

        return response()->json(['message' => 'Support ticket opened.', 'data' => $ticket], 201);
    }

    public function replyTicket(SupportTicket $supportTicket, Request $request): JsonResponse
    {
        $restaurant = $this->tenantContext->restaurant();
        if ((int) $supportTicket->restaurant_id !== (int) $restaurant->id) {
            $this->audit->recordSecurityEvent('cross_tenant_blocked', 'high', $request->user(), $restaurant->id, $request, [
                'target_ticket_id' => $supportTicket->id,
            ]);

            return response()->json(['message' => 'Support ticket not found.'], 404);
        }

        Gate::authorize('reply', $supportTicket);

        $validated = $request->validate(['body' => ['required', 'string', 'min:2', 'max:3000']]);

        $msg = SupportTicketMessage::create([
            'ticket_id' => $supportTicket->id,
            'sender_id' => $request->user()->id,
            'body' => $validated['body'],
            'is_internal_note' => false,
        ]);

        $supportTicket->forceFill([
            'last_reply_at' => now(),
            'status' => 'open',
        ])->save();

        return response()->json(['message' => 'Reply added.', 'data' => $msg->load('sender:id,name,email,account_scope')], 201);
    }
}
