<?php

namespace App\Services;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePaymentAllocation;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Restaurant;
use App\Models\RestaurantSetting;
use App\Models\User;
use App\Support\MoneyMath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Authoritative Customer Invoice Engine (Domain A).
 * Creates immutable sequential invoices with full legal, tax, and multilingual snapshots.
 */
class CustomerInvoiceService
{
    public function __construct(
        private readonly InvoiceSequenceService $sequences,
        private readonly SecurityAuditService $audit,
    ) {}

    /**
     * Issue an immutable customer invoice from an authorized restaurant order.
     *
     * @param  array<string, mixed>  $options
     */
    public function issueFromOrder(
        Order $order,
        ?User $actor = null,
        array $options = [],
        ?Request $request = null
    ): Invoice {
        $invoiceType = (string) ($options['invoice_type'] ?? 'commercial_invoice');
        if (! in_array($invoiceType, ['commercial_invoice', 'simplified_receipt'], true)) {
            throw ValidationException::withMessages(['invoice_type' => ['Unsupported invoice type.']]);
        }

        $formatTemplate = (string) ($options['format_template'] ?? 'a4');
        if (! in_array($formatTemplate, ['a4', 'thermal_80mm', 'thermal_58mm'], true)) {
            throw ValidationException::withMessages(['format_template' => ['Unsupported invoice format template.']]);
        }

        return DB::transaction(function () use ($order, $actor, $options, $invoiceType, $formatTemplate, $request): Invoice {
            /** @var Order $lockedOrder */
            $lockedOrder = Order::withoutGlobalScopes()
                ->where('restaurant_id', $order->restaurant_id)
                ->lockForUpdate()
                ->findOrFail($order->id);

            $existing = Invoice::withoutGlobalScopes()
                ->where('restaurant_id', $lockedOrder->restaurant_id)
                ->where('order_id', $lockedOrder->id)
                ->with(['items', 'creditNotes', 'paymentAllocations'])
                ->first();

            if ($existing) {
                return $existing;
            }

            if (in_array($lockedOrder->status, [OrderStatus::CANCELLED, OrderStatus::REJECTED], true)) {
                throw ValidationException::withMessages(['order' => ['Cancelled or rejected orders cannot be invoiced.']]);
            }

            /** @var Restaurant $restaurant */
            $restaurant = Restaurant::query()
                ->with('settings')
                ->findOrFail($lockedOrder->restaurant_id);

            $settings = $restaurant->settings ?: new RestaurantSetting([
                'restaurant_id' => $restaurant->id,
                'tax_rate_bps' => (int) $lockedOrder->tax_rate_bps_snapshot,
                'tax_inclusive' => (bool) $lockedOrder->tax_inclusive_snapshot,
                'service_charge_bps' => (int) $lockedOrder->service_charge_bps_snapshot,
                'tax_regime' => 'tva_standard',
                'invoice_prefix' => 'INV',
                'credit_note_prefix' => 'CN',
                'invoice_number_format' => '{PREFIX}-{YYYY}-{SEQ:6}',
            ]);

            $locale = $this->resolveLocale((string) ($options['locale'] ?? $lockedOrder->locale ?? $restaurant->default_locale ?? 'en'));
            $issuedAt = now();
            $allocation = $this->sequences->allocateCustomerNumber($restaurant, $invoiceType, (int) $issuedAt->format('Y'));

            $lockedOrder->load(['items', 'payments']);

            $capturedPayments = $lockedOrder->payments->filter(
                fn ($p) => in_array($p->status?->value ?? (string) $p->status, [PaymentStatus::PAID->value, PaymentStatus::PARTIALLY_REFUNDED->value], true)
            );
            $paidMinor = max(0, (int) $lockedOrder->paid_minor);
            if ($paidMinor === 0 && $capturedPayments->isNotEmpty()) {
                $paidMinor = (int) $capturedPayments->sum('amount_minor');
            }
            $totalMinor = (int) $lockedOrder->total_minor;
            $remainingMinor = max(0, $totalMinor - $paidMinor);

            $restaurantSnapshot = [
                'name' => $restaurant->name,
                'legal_name' => $restaurant->legal_name ?: $restaurant->name,
                'translations' => $restaurant->translations ?? [],
                'logo_path' => $restaurant->logo_path,
                'email' => $restaurant->email,
                'phone' => $restaurant->phone,
                'address_line' => $restaurant->address_line,
                'city' => $restaurant->city,
                'state_province' => $restaurant->state_province,
                'postal_code' => $restaurant->postal_code,
                'country_code' => $restaurant->country_code,
                'currency_code' => $lockedOrder->currency_code ?: $restaurant->currency_code,
                'currency_minor_unit' => (int) ($lockedOrder->currency_minor_unit_snapshot ?: $restaurant->currency_minor_unit ?: 2),
            ];

            $legalSnapshot = [
                'legal_entity_form' => $settings->legal_entity_form,
                'commercial_register_number' => $restaurant->commercial_register_number,
                'tax_id_number' => $restaurant->tax_id_number,
                'statistical_id_nis' => $settings->statistical_id_nis,
                'tax_article_number' => $settings->tax_article_number,
                'share_capital_text' => $settings->share_capital_text,
                'tax_regime' => $settings->tax_regime ?: 'tva_standard',
                'invoice_prefix' => $allocation['prefix'],
                'invoice_number_format' => $allocation['format'],
                'footer_text' => $this->resolveLocalizedFooter($settings->invoice_footer_text, $locale),
                'legal_footer_note' => $this->resolveLocalizedFooter($settings->legal_footer_note, $locale),
                'template_notice' => $this->templateNoticeForLocale($locale),
            ];

            $customerSnapshot = [
                'name' => $lockedOrder->customer_name ?: $this->walkInCustomerLabel($locale),
                'phone' => $lockedOrder->customer_phone,
                'order_type' => $lockedOrder->order_type?->value ?? (string) $lockedOrder->order_type,
                'table_label' => $lockedOrder->table_label_snapshot,
                'order_number' => $lockedOrder->order_number,
                'customer_tax_id' => $options['customer_tax_id'] ?? null,
                'customer_address' => $options['customer_address'] ?? null,
            ];

            $paymentMethod = $lockedOrder->payment_method ?: ($capturedPayments->first()?->method ?? 'cash');
            $paymentSnapshot = [
                'method' => $paymentMethod,
                'status' => $lockedOrder->payment_status?->value ?? (string) $lockedOrder->payment_status,
                'paid_minor' => $paidMinor,
                'remaining_minor' => $remainingMinor,
                'allocations' => $capturedPayments->map(fn ($p) => [
                    'payment_uuid' => $p->uuid,
                    'method' => $p->method,
                    'provider' => $p->provider,
                    'amount_minor' => (int) $p->amount_minor,
                    'paid_at' => $p->paid_at?->toIso8601String(),
                ])->values()->all(),
            ];

            $taxBreakdown = [
                'tax_inclusive' => (bool) $lockedOrder->tax_inclusive_snapshot,
                'tax_rate_bps' => (int) $lockedOrder->tax_rate_bps_snapshot,
                'service_charge_bps' => (int) $lockedOrder->service_charge_bps_snapshot,
                'tax_regime' => $legalSnapshot['tax_regime'],
                'labels' => $this->labelsForLocale($locale),
            ];

            /** @var Invoice $invoice */
            $invoice = Invoice::withoutGlobalScopes()->create([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $restaurant->id,
                'order_id' => $lockedOrder->id,
                'issued_by' => $actor?->id,
                'invoice_number' => $allocation['number'],
                'invoice_type' => $invoiceType,
                'document_status' => 'issued',
                'issued_at' => $issuedAt,
                'currency_code' => $lockedOrder->currency_code ?: $restaurant->currency_code,
                'currency_minor_unit' => (int) ($lockedOrder->currency_minor_unit_snapshot ?: $restaurant->currency_minor_unit ?: 2),
                'subtotal_minor' => (int) $lockedOrder->subtotal_minor,
                'discount_minor' => (int) $lockedOrder->discount_minor,
                'tax_minor' => (int) $lockedOrder->tax_minor,
                'service_charge_minor' => (int) $lockedOrder->service_charge_minor,
                'total_minor' => $totalMinor,
                'paid_minor' => $paidMinor,
                'remaining_minor' => $remainingMinor,
                'credited_minor' => 0,
                'sequence_year' => $allocation['year'],
                'sequence_number' => $allocation['sequence'],
                'payment_method' => $paymentMethod,
                'payment_status' => $lockedOrder->payment_status?->value ?? (string) $lockedOrder->payment_status,
                'locale' => $locale,
                'restaurant_snapshot' => $restaurantSnapshot,
                'customer_snapshot' => $customerSnapshot,
                'tax_breakdown' => $taxBreakdown,
                'payment_snapshot' => $paymentSnapshot,
                'legal_snapshot' => $legalSnapshot,
                'format_template' => $formatTemplate,
                'is_immutable' => true,
            ]);

            $this->snapshotItems($invoice, $lockedOrder, (int) $lockedOrder->tax_rate_bps_snapshot);

            foreach ($capturedPayments as $payment) {
                InvoicePaymentAllocation::withoutGlobalScopes()->create([
                    'restaurant_id' => $restaurant->id,
                    'invoice_id' => $invoice->id,
                    'payment_id' => $payment->id,
                    'allocated_minor' => (int) $payment->amount_minor,
                    'currency_code' => $payment->currency_code ?: $invoice->currency_code,
                    'payment_method' => $payment->method ?: 'cash',
                    'allocated_at' => $payment->paid_at ?: $issuedAt,
                ]);
            }

            if ($actor) {
                $this->audit->recordAudit(
                    'invoice.issued',
                    'restaurant_user',
                    $actor,
                    $restaurant->id,
                    Invoice::class,
                    $invoice->id,
                    null,
                    [
                        'invoice_number' => $invoice->invoice_number,
                        'invoice_type' => $invoice->invoice_type,
                        'order_id' => $lockedOrder->id,
                        'total_minor' => $invoice->total_minor,
                        'currency_code' => $invoice->currency_code,
                    ],
                    $request
                );
            }

            return $invoice->fresh(['items', 'creditNotes', 'paymentAllocations', 'order']);
        });
    }

    private function snapshotItems(Invoice $invoice, Order $order, int $taxRateBps): void
    {
        $items = $order->items;
        $totalSubtotal = max(0, (int) $items->sum('line_total_minor'));
        $remainingTaxToAllocate = max(0, (int) $order->tax_minor);
        $count = $items->count();

        foreach ($items as $idx => $item) {
            /** @var OrderItem $item */
            $lineTotal = (int) $item->line_total_minor;
            if ($idx === $count - 1) {
                $lineTax = $remainingTaxToAllocate;
            } else {
                $lineTax = $totalSubtotal > 0
                    ? MoneyMath::prorate((int) $order->tax_minor, $lineTotal, $totalSubtotal)
                    : 0;
                $remainingTaxToAllocate = max(0, $remainingTaxToAllocate - $lineTax);
            }

            InvoiceItem::withoutGlobalScopes()->create([
                'restaurant_id' => $invoice->restaurant_id,
                'invoice_id' => $invoice->id,
                'order_item_id' => $item->id,
                'product_name' => $item->product_name_snapshot ?: ['en' => 'Item'],
                'variation_name' => $item->variation_name_snapshot,
                'quantity' => (int) $item->quantity,
                'credited_quantity' => 0,
                'unit_price_minor' => (int) $item->unit_price_minor,
                'unit_extras_minor' => (int) ($item->extras_unit_minor ?? 0),
                'extras_snapshot' => $item->extras_snapshot ?? [],
                'tax_rate_bps' => $taxRateBps,
                'tax_minor' => $lineTax,
                'line_total_minor' => $lineTotal,
                'credited_minor' => 0,
            ]);
        }
    }

    private function resolveLocale(string $candidate): string
    {
        return in_array($candidate, ['en', 'fr', 'ar'], true) ? $candidate : 'en';
    }

    private function resolveLocalizedFooter(?array $footer, string $locale): ?string
    {
        if (! $footer) {
            return null;
        }

        $value = $footer[$locale] ?? $footer['en'] ?? $footer['fr'] ?? $footer['ar'] ?? null;

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function walkInCustomerLabel(string $locale): string
    {
        return match ($locale) {
            'ar' => 'زبون عابر',
            'fr' => 'Client comptoir',
            default => 'Walk-in Guest',
        };
    }

    private function templateNoticeForLocale(string $locale): string
    {
        return match ($locale) {
            'ar' => 'نموذج فاتورة تجارية قابل للتخصيص ويخضع للمراجعة الجبائية المحلية.',
            'fr' => 'Modele de facture commerciale configurable soumis a la validation fiscale locale.',
            default => 'Configurable commercial invoice template subject to local statutory fiscal verification.',
        };
    }

    /**
     * @return array<string, string>
     */
    private function labelsForLocale(string $locale): array
    {
        return match ($locale) {
            'ar' => [
                'invoice_title' => 'فاتورة تجارية',
                'receipt_title' => 'إيصال استهلاك',
                'subtotal' => 'المجموع الفرعي',
                'discount' => 'الخصم',
                'tax' => 'الضريبة (TVA)',
                'service_charge' => 'رسوم الخدمة',
                'total' => 'المبلغ الإجمالي المستحق',
                'paid' => 'المدفوع',
                'remaining' => 'المتبقي',
                'payment_method' => 'طريقة الدفع',
                'item' => 'المنتج',
                'qty' => 'الكمية',
                'unit_price' => 'سعر الوحدة',
                'line_total' => 'الإجمالي',
            ],
            'fr' => [
                'invoice_title' => 'Facture Commerciale',
                'receipt_title' => 'Ticket de Caisse',
                'subtotal' => 'Sous-total',
                'discount' => 'Remise',
                'tax' => 'TVA',
                'service_charge' => 'Frais de service',
                'total' => 'Total TTC',
                'paid' => 'Montant paye',
                'remaining' => 'Reste a payer',
                'payment_method' => 'Mode de paiement',
                'item' => 'Article',
                'qty' => 'Qte',
                'unit_price' => 'Prix unitaire',
                'line_total' => 'Total',
            ],
            default => [
                'invoice_title' => 'Commercial Invoice',
                'receipt_title' => 'Sales Receipt',
                'subtotal' => 'Subtotal',
                'discount' => 'Discount',
                'tax' => 'Tax (VAT)',
                'service_charge' => 'Service Charge',
                'total' => 'Total Due',
                'paid' => 'Amount Paid',
                'remaining' => 'Balance Due',
                'payment_method' => 'Payment Method',
                'item' => 'Description',
                'qty' => 'Qty',
                'unit_price' => 'Unit Price',
                'line_total' => 'Amount',
            ],
        };
    }
}
