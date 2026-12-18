<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BillingCycle;
use App\Models\PaymentWebhookEvent;
use App\Models\Plan;
use App\Models\PlatformInvoice;
use App\Models\Subscription;
use App\Models\SubscriptionPayment;
use App\Services\Billing\SubscriptionGatewayRegistry;
use App\Services\PdfDocumentService;
use App\Services\PlanQuotaService;
use App\Services\SubscriptionBillingService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Domain B: Platform Subscription Billing API (Tenant & Developer Admin).
 * Strictly isolated from restaurant customer POS invoices.
 */
class PlatformBillingController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly SubscriptionBillingService $billing,
        private readonly SubscriptionGatewayRegistry $gateways,
        private readonly PlanQuotaService $quotas,
        private readonly PdfDocumentService $pdf,
    ) {}

    public function plans(): JsonResponse
    {
        $plans = Plan::query()
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        return response()->json([
            'data' => $plans,
            'gateways' => $this->gateways->catalog(),
        ]);
    }

    public function gateways(): JsonResponse
    {
        return response()->json(['data' => $this->gateways->catalog()]);
    }

    public function subscription(): JsonResponse
    {
        Gate::authorize('viewOverview', Subscription::class);
        $restaurant = $this->tenantContext->restaurant();

        $subscription = Subscription::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->with(['plan', 'pendingPlan', 'items', 'events' => fn ($q) => $q->limit(15)])
            ->latest('id')
            ->first();

        return response()->json([
            'data' => [
                'subscription' => $subscription,
                'limits' => $this->quotas->resolveLimits($restaurant),
                'usage' => $this->quotas->currentUsage($restaurant),
                'gateways' => $this->gateways->catalog(),
            ],
        ]);
    }

    public function subscribe(Request $request): JsonResponse
    {
        Gate::authorize('subscribe', Subscription::class);
        $restaurant = $this->tenantContext->restaurant();

        $validated = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'billing_cycle' => ['required', 'string', Rule::in(['monthly', 'yearly'])],
            'provider' => ['sometimes', 'string', Rule::in(['sandbox_test', 'manual_transfer', 'chargily_v2'])],
            'reference_number' => ['nullable', 'string', 'max:120'],
            'locale' => ['sometimes', 'string', Rule::in(['en', 'fr', 'ar'])],
        ]);

        $plan = Plan::query()->findOrFail((int) $validated['plan_id']);
        $provider = (string) ($validated['provider'] ?? config('services.billing.default_gateway', 'sandbox_test'));

        $adapter = $this->gateways->resolve($provider);
        if ($adapter->configurationStatus() === 'pending_credentials') {
            return response()->json([
                'message' => "Payment gateway [{$provider}] is currently pending merchant API credentials configuration.",
                'gateway_status' => 'pending_credentials',
            ], 422);
        }

        $result = $this->billing->subscribe(
            $restaurant,
            $plan,
            $validated['billing_cycle'],
            $provider,
            $request->user(),
            $validated,
            $request
        );

        return response()->json(['data' => $result], 201);
    }

    public function changePlan(Request $request): JsonResponse
    {
        $restaurant = $this->tenantContext->restaurant();
        $subscription = Subscription::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->latest('id')
            ->firstOrFail();

        Gate::authorize('changePlan', $subscription);

        $validated = $request->validate([
            'plan_id' => ['required', 'integer', 'exists:plans,id'],
            'billing_cycle' => ['required', 'string', Rule::in(['monthly', 'yearly'])],
            'provider' => ['sometimes', 'string', Rule::in(['sandbox_test', 'manual_transfer', 'chargily_v2'])],
        ]);

        $targetPlan = Plan::query()->findOrFail((int) $validated['plan_id']);
        $provider = (string) ($validated['provider'] ?? config('services.billing.default_gateway', 'sandbox_test'));

        $adapter = $this->gateways->resolve($provider);
        if ($adapter->configurationStatus() === 'pending_credentials') {
            return response()->json([
                'message' => "Payment gateway [{$provider}] is currently pending merchant API credentials configuration.",
                'gateway_status' => 'pending_credentials',
            ], 422);
        }

        $result = $this->billing->changePlan(
            $subscription,
            $targetPlan,
            $validated['billing_cycle'],
            $provider,
            $request->user(),
            $request
        );

        return response()->json(['data' => $result]);
    }

    public function cancel(Request $request): JsonResponse
    {
        $restaurant = $this->tenantContext->restaurant();
        $subscription = Subscription::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->latest('id')
            ->firstOrFail();

        Gate::authorize('cancel', $subscription);

        $validated = $request->validate([
            'immediate' => ['sometimes', 'boolean'],
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        $updated = $this->billing->cancel(
            $subscription,
            (bool) ($validated['immediate'] ?? false),
            $validated['reason'] ?? null,
            $request->user(),
            $request
        );

        return response()->json(['data' => $updated]);
    }

    public function invoices(): JsonResponse
    {
        Gate::authorize('viewAny', PlatformInvoice::class);
        $restaurant = $this->tenantContext->restaurant();

        $invoices = PlatformInvoice::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->with(['subscription.plan:id,code,name', 'billingCycle'])
            ->latest('issued_at')
            ->paginate(20);

        return response()->json($invoices);
    }

    public function showInvoice(PlatformInvoice $platformInvoice): JsonResponse
    {
        Gate::authorize('view', $platformInvoice);

        return response()->json(['data' => $platformInvoice->load(['subscription.plan', 'billingCycle'])]);
    }

    public function invoicePdf(Request $request, PlatformInvoice $platformInvoice): Response
    {
        Gate::authorize('download', $platformInvoice);

        $validated = $request->validate([
            'locale' => ['sometimes', 'string', Rule::in(['en', 'fr', 'ar'])],
        ]);

        $rendered = $this->pdf->renderPlatformInvoice($platformInvoice, $validated['locale'] ?? null);

        return response($rendered['binary'], 200, [
            'Content-Type' => $rendered['mime'],
            'Content-Disposition' => 'inline; filename="'.$rendered['filename'].'"',
            'X-PDF-SHA256' => $rendered['sha256'],
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function payments(): JsonResponse
    {
        Gate::authorize('viewPayments', Subscription::class);
        $restaurant = $this->tenantContext->restaurant();

        $payments = SubscriptionPayment::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->with('subscription.plan:id,code,name')
            ->latest('id')
            ->paginate(20);

        return response()->json($payments);
    }

    public function cycles(): JsonResponse
    {
        Gate::authorize('viewPayments', Subscription::class);
        $restaurant = $this->tenantContext->restaurant();

        $cycles = BillingCycle::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->with(['plan:id,code,name', 'platformInvoice:id,uuid,billing_cycle_id,invoice_number,status,total_minor'])
            ->latest('period_start')
            ->paginate(20);

        return response()->json($cycles);
    }

    // Platform developer admin endpoints
    public function developerInvoices(): JsonResponse
    {
        $invoices = PlatformInvoice::withoutGlobalScopes()
            ->with(['subscription.plan:id,code,name', 'billingCycle'])
            ->latest('issued_at')
            ->paginate(30);

        return response()->json($invoices);
    }

    public function developerWebhooks(): JsonResponse
    {
        $events = PaymentWebhookEvent::query()
            ->latest('received_at')
            ->paginate(40);

        return response()->json($events);
    }

    public function developerProcessCycles(): JsonResponse
    {
        return response()->json(['data' => $this->billing->processDueCycles()]);
    }

    public function developerMarkInvoicePaid(Request $request, PlatformInvoice $platformInvoice): JsonResponse
    {
        $payment = SubscriptionPayment::withoutGlobalScopes()
            ->where('restaurant_id', $platformInvoice->restaurant_id)
            ->where('subscription_id', $platformInvoice->subscription_id)
            ->whereIn('status', ['pending', 'submitted'])
            ->latest('id')
            ->first();

        $settled = $this->billing->markPlatformInvoicePaid(
            $platformInvoice,
            $payment,
            (string) ($request->input('external_reference') ?: 'ADMIN-CONFIRMED'),
            $request->user()
        );

        return response()->json(['data' => $settled]);
    }
}
