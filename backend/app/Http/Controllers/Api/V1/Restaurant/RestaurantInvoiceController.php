<?php

namespace App\Http\Controllers\Api\V1\Restaurant;

use App\Http\Controllers\Controller;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Order;
use App\Services\CreditNoteService;
use App\Services\CustomerInvoiceService;
use App\Services\PdfDocumentService;
use App\Support\TenantContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Domain A: Restaurant Customer Invoices & Credit Notes API.
 * Strictly tenant-isolated and immutable (no PUT/PATCH/DELETE endpoints on issued financial documents).
 */
class RestaurantInvoiceController extends Controller
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly CustomerInvoiceService $invoices,
        private readonly CreditNoteService $creditNotes,
        private readonly PdfDocumentService $pdf,
    ) {}

    public function index(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Invoice::class);
        $restaurant = $this->tenantContext->restaurant();

        $query = Invoice::withoutGlobalScopes()
            ->where('restaurant_id', $restaurant->id)
            ->with(['order:id,uuid,order_number,order_type,status,table_label_snapshot', 'creditNotes:id,uuid,invoice_id,credit_note_number,credit_type,status,total_credited_minor,issued_at'])
            ->latest('issued_at');

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(function ($q) use ($search): void {
                $q->where('invoice_number', 'like', "%{$search}%");
            });
        }

        if ($status = $request->query('document_status')) {
            $query->where('document_status', (string) $status);
        }

        if ($type = $request->query('invoice_type')) {
            $query->where('invoice_type', (string) $type);
        }

        $paginator = $query->paginate(min(50, max(5, (int) $request->query('per_page', 20))));

        return response()->json($paginator);
    }

    public function issue(Request $request): JsonResponse
    {
        Gate::authorize('issue', Invoice::class);
        $restaurant = $this->tenantContext->restaurant();

        $validated = $request->validate([
            'order_id' => ['nullable', 'integer'],
            'order_uuid' => ['nullable', 'string', 'max:64'],
            'invoice_type' => ['sometimes', 'string', Rule::in(['commercial_invoice', 'simplified_receipt'])],
            'format_template' => ['sometimes', 'string', Rule::in(['a4', 'thermal_80mm', 'thermal_58mm'])],
            'locale' => ['sometimes', 'string', Rule::in(['en', 'fr', 'ar'])],
            'customer_tax_id' => ['nullable', 'string', 'max:64'],
            'customer_address' => ['nullable', 'string', 'max:255'],
        ]);

        if (empty($validated['order_id']) && empty($validated['order_uuid'])) {
            return response()->json(['message' => 'An order_id or order_uuid is required.'], 422);
        }

        $orderQuery = Order::withoutGlobalScopes()->where('restaurant_id', $restaurant->id);
        $order = ! empty($validated['order_uuid'])
            ? $orderQuery->where('uuid', $validated['order_uuid'])->first()
            : $orderQuery->find((int) $validated['order_id']);

        if (! $order) {
            return response()->json(['message' => 'Order not found within this restaurant.'], 404);
        }

        $invoice = $this->invoices->issueFromOrder($order, $request->user(), $validated, $request);

        return response()->json(['data' => $invoice], 201);
    }

    public function show(Invoice $invoice): JsonResponse
    {
        Gate::authorize('view', $invoice);

        $invoice->load([
            'items',
            'creditNotes.items',
            'creditNotes.issuer:id,name',
            'creditNotes.approver:id,name',
            'paymentAllocations',
            'order:id,uuid,order_number,order_type,status,payment_status,table_label_snapshot',
            'issuer:id,name',
        ]);

        return response()->json(['data' => $invoice]);
    }

    public function receipt(Invoice $invoice): JsonResponse
    {
        Gate::authorize('view', $invoice);
        $invoice->loadMissing('items');

        return response()->json([
            'data' => [
                'uuid' => $invoice->uuid,
                'invoice_number' => $invoice->invoice_number,
                'invoice_type' => $invoice->invoice_type,
                'document_status' => $invoice->document_status,
                'issued_at' => $invoice->issued_at?->toIso8601String(),
                'currency_code' => $invoice->currency_code,
                'currency_minor_unit' => $invoice->currency_minor_unit,
                'locale' => $invoice->locale,
                'subtotal_minor' => $invoice->subtotal_minor,
                'discount_minor' => $invoice->discount_minor,
                'tax_minor' => $invoice->tax_minor,
                'service_charge_minor' => $invoice->service_charge_minor,
                'total_minor' => $invoice->total_minor,
                'paid_minor' => $invoice->paid_minor,
                'remaining_minor' => $invoice->remaining_minor,
                'credited_minor' => $invoice->credited_minor,
                'payment_method' => $invoice->payment_method,
                'payment_status' => $invoice->payment_status,
                'restaurant_snapshot' => $invoice->restaurant_snapshot,
                'customer_snapshot' => $invoice->customer_snapshot,
                'legal_snapshot' => $invoice->legal_snapshot,
                'tax_breakdown' => $invoice->tax_breakdown,
                'items' => $invoice->items,
                'thermal_widths_supported' => ['58mm', '80mm'],
                'print_mode' => 'browser_print_and_pdf',
            ],
        ]);
    }

    public function pdf(Request $request, Invoice $invoice): Response
    {
        Gate::authorize('download', $invoice);

        $validated = $request->validate([
            'format' => ['sometimes', 'string', Rule::in(['a4', 'thermal_80mm', 'thermal_58mm'])],
            'locale' => ['sometimes', 'string', Rule::in(['en', 'fr', 'ar'])],
        ]);

        $rendered = $this->pdf->renderCustomerInvoice(
            $invoice,
            (string) ($validated['format'] ?? $invoice->format_template ?? 'a4'),
            $validated['locale'] ?? null
        );

        return response($rendered['binary'], 200, [
            'Content-Type' => $rendered['mime'],
            'Content-Disposition' => 'inline; filename="'.$rendered['filename'].'"',
            'X-PDF-SHA256' => $rendered['sha256'],
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function listCreditNotes(Invoice $invoice): JsonResponse
    {
        Gate::authorize('view', $invoice);

        $notes = CreditNote::withoutGlobalScopes()
            ->where('restaurant_id', $invoice->restaurant_id)
            ->where('invoice_id', $invoice->id)
            ->with(['items', 'issuer:id,name', 'approver:id,name'])
            ->latest('id')
            ->get();

        return response()->json(['data' => $notes]);
    }

    public function storeCreditNote(Request $request, Invoice $invoice): JsonResponse
    {
        Gate::authorize('view', $invoice);
        Gate::authorize('create', CreditNote::class);

        $validated = $request->validate([
            'credit_type' => ['required', 'string', Rule::in(['full', 'partial', 'item'])],
            'reason' => ['required', 'string', 'min:3', 'max:500'],
            'amount_minor' => ['nullable', 'integer', 'min:1'],
            'pos_refund_id' => ['nullable', 'integer'],
            'locale' => ['sometimes', 'string', Rule::in(['en', 'fr', 'ar'])],
            'items' => ['nullable', 'array'],
            'items.*.invoice_item_id' => ['required_with:items', 'integer'],
            'items.*.quantity' => ['required_with:items', 'integer', 'min:1'],
        ]);

        $creditNote = $this->creditNotes->issue($invoice, $validated, $request->user(), $request);

        return response()->json(['data' => $creditNote], 201);
    }

    public function approveCreditNote(Request $request, CreditNote $creditNote): JsonResponse
    {
        Gate::authorize('approve', $creditNote);

        $approved = $this->creditNotes->approve($creditNote, $request->user(), $request);

        return response()->json(['data' => $approved]);
    }

    public function creditNotePdf(Request $request, CreditNote $creditNote): Response
    {
        Gate::authorize('download', $creditNote);

        $validated = $request->validate([
            'locale' => ['sometimes', 'string', Rule::in(['en', 'fr', 'ar'])],
        ]);

        $rendered = $this->pdf->renderCreditNote($creditNote, $validated['locale'] ?? null);

        return response($rendered['binary'], 200, [
            'Content-Type' => $rendered['mime'],
            'Content-Disposition' => 'inline; filename="'.$rendered['filename'].'"',
            'X-PDF-SHA256' => $rendered['sha256'],
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
