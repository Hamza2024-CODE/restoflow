<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Models\CreditNoteItem;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\PosRefund;
use App\Models\Restaurant;
use App\Models\User;
use App\Support\MoneyMath;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Immutable Corrective Credit Note Service.
 * Never alters original invoice figures; issues compensating documents against remaining credit balance.
 */
class CreditNoteService
{
    public function __construct(
        private readonly InvoiceSequenceService $sequences,
        private readonly SecurityAuditService $audit,
    ) {}

    /**
     * Issue or request a full, partial, or item-level credit note referencing an existing issued invoice.
     *
     * @param  array<string, mixed>  $input
     */
    public function issue(
        Invoice $invoice,
        array $input,
        User $actor,
        ?Request $request = null
    ): CreditNote {
        $creditType = (string) ($input['credit_type'] ?? 'partial');
        if (! in_array($creditType, ['full', 'partial', 'item'], true)) {
            throw ValidationException::withMessages(['credit_type' => ['Credit note type must be full, partial, or item.']]);
        }

        $reason = trim((string) ($input['reason'] ?? ''));
        if ($reason === '') {
            throw ValidationException::withMessages(['reason' => ['A correction reason is required to issue a credit note.']]);
        }

        return DB::transaction(function () use ($invoice, $input, $creditType, $reason, $actor, $request): CreditNote {
            /** @var Invoice $lockedInvoice */
            $lockedInvoice = Invoice::withoutGlobalScopes()
                ->where('restaurant_id', $invoice->restaurant_id)
                ->with('items')
                ->lockForUpdate()
                ->findOrFail($invoice->id);

            $alreadyIssuedMinor = (int) $lockedInvoice->credited_minor;
            $pendingReservedMinor = (int) CreditNote::withoutGlobalScopes()
                ->where('invoice_id', $lockedInvoice->id)
                ->where('status', 'pending_approval')
                ->sum('total_credited_minor');

            $remainingCredibleMinor = max(0, (int) $lockedInvoice->total_minor - $alreadyIssuedMinor - $pendingReservedMinor);
            if ($remainingCredibleMinor <= 0) {
                throw ValidationException::withMessages(['invoice' => ['No remaining creditable balance exists on this invoice.']]);
            }

            $posRefundId = null;
            if (! empty($input['pos_refund_id'])) {
                $posRefund = PosRefund::withoutGlobalScopes()
                    ->where('restaurant_id', $lockedInvoice->restaurant_id)
                    ->where('order_id', $lockedInvoice->order_id)
                    ->find((int) $input['pos_refund_id']);

                if (! $posRefund) {
                    throw ValidationException::withMessages(['pos_refund_id' => ['Referenced refund does not belong to this invoice order or restaurant.']]);
                }
                $posRefundId = $posRefund->id;
            }

            $restaurant = Restaurant::query()->findOrFail($lockedInvoice->restaurant_id);
            $canApprove = $actor->hasRestaurantPermission($restaurant, 'invoices.credit_notes.approve');

            $subtotalReversedMinor = 0;
            $taxReversedMinor = 0;
            $serviceReversedMinor = 0;
            $totalCreditedMinor = 0;
            $creditItemsPayload = [];

            if ($creditType === 'full') {
                $totalCreditedMinor = $remainingCredibleMinor;
                $taxReversedMinor = MoneyMath::prorate((int) $lockedInvoice->tax_minor, $totalCreditedMinor, max(1, (int) $lockedInvoice->total_minor));
                $serviceReversedMinor = MoneyMath::prorate((int) $lockedInvoice->service_charge_minor, $totalCreditedMinor, max(1, (int) $lockedInvoice->total_minor));
                $subtotalReversedMinor = max(0, $totalCreditedMinor - $taxReversedMinor - $serviceReversedMinor);

                foreach ($lockedInvoice->items as $invItem) {
                    $pendingItemQty = $this->pendingQuantityForItem($invItem->id);
                    $availableQty = max(0, (int) $invItem->quantity - (int) $invItem->credited_quantity - $pendingItemQty);
                    if ($availableQty > 0) {
                        $lineUnitMinor = intdiv((int) $invItem->line_total_minor, max(1, (int) $invItem->quantity));
                        $lineMinor = min(
                            max(0, (int) $invItem->line_total_minor - (int) $invItem->credited_minor),
                            $lineUnitMinor * $availableQty
                        );
                        $creditItemsPayload[] = [
                            'invoice_item' => $invItem,
                            'quantity' => $availableQty,
                            'unit_price_minor' => $lineUnitMinor,
                            'tax_reversed_minor' => MoneyMath::prorate((int) $invItem->tax_minor, $availableQty, max(1, (int) $invItem->quantity)),
                            'line_total_minor' => $lineMinor,
                        ];
                    }
                }
            } elseif ($creditType === 'partial') {
                $requestedMinor = (int) ($input['amount_minor'] ?? 0);
                if ($requestedMinor <= 0) {
                    throw ValidationException::withMessages(['amount_minor' => ['Partial credit amount must be greater than zero.']]);
                }
                if ($requestedMinor > $remainingCredibleMinor) {
                    throw ValidationException::withMessages([
                        'amount_minor' => ["Credit amount ({$requestedMinor}) exceeds remaining invoice balance ({$remainingCredibleMinor})."],
                    ]);
                }

                $totalCreditedMinor = $requestedMinor;
                $taxReversedMinor = MoneyMath::prorate((int) $lockedInvoice->tax_minor, $totalCreditedMinor, max(1, (int) $lockedInvoice->total_minor));
                $serviceReversedMinor = MoneyMath::prorate((int) $lockedInvoice->service_charge_minor, $totalCreditedMinor, max(1, (int) $lockedInvoice->total_minor));
                $subtotalReversedMinor = max(0, $totalCreditedMinor - $taxReversedMinor - $serviceReversedMinor);
            } else {
                $rawItems = $input['items'] ?? [];
                if (! is_array($rawItems) || $rawItems === []) {
                    throw ValidationException::withMessages(['items' => ['Select at least one invoice item for an item-level credit note.']]);
                }

                $itemsGrossSum = 0;
                $seenIds = [];
                foreach ($rawItems as $idx => $rawLine) {
                    $invItemId = (int) ($rawLine['invoice_item_id'] ?? 0);
                    $qty = (int) ($rawLine['quantity'] ?? 0);

                    if ($invItemId <= 0 || isset($seenIds[$invItemId])) {
                        throw ValidationException::withMessages(["items.{$idx}.invoice_item_id" => ['Each invoice line can only appear once in a credit note.']]);
                    }
                    $seenIds[$invItemId] = true;

                    /** @var InvoiceItem|null $invItem */
                    $invItem = $lockedInvoice->items->firstWhere('id', $invItemId);
                    if (! $invItem || (int) $invItem->restaurant_id !== (int) $lockedInvoice->restaurant_id) {
                        throw ValidationException::withMessages(["items.{$idx}.invoice_item_id" => ['Selected line item does not belong to this invoice.']]);
                    }

                    $pendingItemQty = $this->pendingQuantityForItem($invItem->id);
                    $availableQty = max(0, (int) $invItem->quantity - (int) $invItem->credited_quantity - $pendingItemQty);
                    if ($qty < 1 || $qty > $availableQty) {
                        throw ValidationException::withMessages([
                            "items.{$idx}.quantity" => ["Requested credit quantity ({$qty}) exceeds available quantity ({$availableQty})."],
                        ]);
                    }

                    $lineRemainingMinor = max(0, (int) $invItem->line_total_minor - (int) $invItem->credited_minor);
                    $lineTotalMinor = $qty === (int) $invItem->quantity
                        ? $lineRemainingMinor
                        : min($lineRemainingMinor, MoneyMath::prorate((int) $invItem->line_total_minor, $qty, max(1, (int) $invItem->quantity)));
                    $lineTaxMinor = MoneyMath::prorate((int) $invItem->tax_minor, $qty, max(1, (int) $invItem->quantity));

                    $itemsGrossSum += $lineTotalMinor;
                    $taxReversedMinor += $lineTaxMinor;

                    $creditItemsPayload[] = [
                        'invoice_item' => $invItem,
                        'quantity' => $qty,
                        'unit_price_minor' => intdiv($lineTotalMinor, $qty),
                        'tax_reversed_minor' => $lineTaxMinor,
                        'line_total_minor' => $lineTotalMinor,
                    ];
                }

                // Pro-rate overall invoice net total ratio if invoice had order-level discount or service charge
                if ((int) $lockedInvoice->subtotal_minor > 0 && (int) $lockedInvoice->subtotal_minor !== (int) $lockedInvoice->total_minor) {
                    $totalCreditedMinor = min(
                        $remainingCredibleMinor,
                        MoneyMath::prorate((int) $lockedInvoice->total_minor, $itemsGrossSum, (int) $lockedInvoice->subtotal_minor)
                    );
                } else {
                    $totalCreditedMinor = min($remainingCredibleMinor, $itemsGrossSum);
                }

                $taxReversedMinor = MoneyMath::prorate((int) $lockedInvoice->tax_minor, $totalCreditedMinor, max(1, (int) $lockedInvoice->total_minor));
                $serviceReversedMinor = MoneyMath::prorate((int) $lockedInvoice->service_charge_minor, $totalCreditedMinor, max(1, (int) $lockedInvoice->total_minor));
                $subtotalReversedMinor = max(0, $totalCreditedMinor - $taxReversedMinor - $serviceReversedMinor);
            }

            if ($totalCreditedMinor <= 0 || $totalCreditedMinor > $remainingCredibleMinor) {
                throw ValidationException::withMessages([
                    'amount_minor' => ['Computed credit note total is invalid or exceeds remaining refundable balance.'],
                ]);
            }

            $issuedAt = now();
            $allocation = $this->sequences->allocateCustomerNumber($restaurant, 'credit_note', (int) $issuedAt->format('Y'));

            /** @var CreditNote $creditNote */
            $creditNote = CreditNote::withoutGlobalScopes()->create([
                'uuid' => (string) Str::uuid(),
                'restaurant_id' => $lockedInvoice->restaurant_id,
                'invoice_id' => $lockedInvoice->id,
                'pos_refund_id' => $posRefundId,
                'issued_by' => $actor->id,
                'approved_by' => $canApprove ? $actor->id : null,
                'credit_note_number' => $allocation['number'],
                'original_invoice_number' => $lockedInvoice->invoice_number,
                'credit_type' => $creditType,
                'status' => $canApprove ? 'issued' : 'pending_approval',
                'currency_code' => $lockedInvoice->currency_code,
                'currency_minor_unit' => (int) ($lockedInvoice->currency_minor_unit ?: 2),
                'locale' => (string) ($input['locale'] ?? $lockedInvoice->locale ?? 'en'),
                'subtotal_reversed_minor' => $subtotalReversedMinor,
                'tax_reversed_minor' => $taxReversedMinor,
                'service_reversed_minor' => $serviceReversedMinor,
                'total_credited_minor' => $totalCreditedMinor,
                'reason' => $reason,
                'restaurant_snapshot' => $lockedInvoice->restaurant_snapshot,
                'customer_snapshot' => $lockedInvoice->customer_snapshot,
                'legal_snapshot' => $lockedInvoice->legal_snapshot ?? [],
                'issued_at' => $issuedAt,
            ]);

            foreach ($creditItemsPayload as $line) {
                /** @var InvoiceItem $invItem */
                $invItem = $line['invoice_item'];

                CreditNoteItem::withoutGlobalScopes()->create([
                    'restaurant_id' => $lockedInvoice->restaurant_id,
                    'credit_note_id' => $creditNote->id,
                    'invoice_item_id' => $invItem->id,
                    'product_name' => $invItem->product_name,
                    'variation_name' => $invItem->variation_name,
                    'quantity' => $line['quantity'],
                    'unit_price_minor' => $line['unit_price_minor'],
                    'tax_reversed_minor' => $line['tax_reversed_minor'],
                    'line_total_minor' => $line['line_total_minor'],
                ]);
            }

            if ($canApprove) {
                $this->applyToOriginalInvoice($lockedInvoice, $creditNote, $creditItemsPayload);
            }

            $this->audit->recordAudit(
                $canApprove ? 'credit_note.issued' : 'credit_note.requested',
                'restaurant_user',
                $actor,
                $lockedInvoice->restaurant_id,
                CreditNote::class,
                $creditNote->id,
                null,
                [
                    'credit_note_number' => $creditNote->credit_note_number,
                    'original_invoice_number' => $lockedInvoice->invoice_number,
                    'credit_type' => $creditType,
                    'total_credited_minor' => $totalCreditedMinor,
                    'status' => $creditNote->status,
                ],
                $request
            );

            return $creditNote->fresh(['items', 'invoice', 'issuer:id,name', 'approver:id,name']);
        });
    }

    public function approve(CreditNote $creditNote, User $approver, ?Request $request = null): CreditNote
    {
        return DB::transaction(function () use ($creditNote, $approver, $request): CreditNote {
            /** @var CreditNote $lockedNote */
            $lockedNote = CreditNote::withoutGlobalScopes()
                ->where('restaurant_id', $creditNote->restaurant_id)
                ->with(['items.invoiceItem', 'invoice'])
                ->lockForUpdate()
                ->findOrFail($creditNote->id);

            if ($lockedNote->status !== 'pending_approval') {
                throw ValidationException::withMessages(['credit_note' => ['Only pending credit notes can be approved.']]);
            }

            /** @var Invoice $lockedInvoice */
            $lockedInvoice = Invoice::withoutGlobalScopes()
                ->where('restaurant_id', $lockedNote->restaurant_id)
                ->lockForUpdate()
                ->findOrFail($lockedNote->invoice_id);

            $lockedNote->forceFill([
                'status' => 'issued',
                'approved_by' => $approver->id,
                'issued_at' => now(),
            ])->save();

            $payload = $lockedNote->items->map(fn ($item) => [
                'invoice_item' => $item->invoiceItem,
                'quantity' => (int) $item->quantity,
                'line_total_minor' => (int) $item->line_total_minor,
            ])->filter(fn ($row) => $row['invoice_item'] !== null)->all();

            $this->applyToOriginalInvoice($lockedInvoice, $lockedNote, $payload);

            $this->audit->recordAudit(
                'credit_note.approved',
                'restaurant_user',
                $approver,
                $lockedInvoice->restaurant_id,
                CreditNote::class,
                $lockedNote->id,
                ['status' => 'pending_approval'],
                ['status' => 'issued', 'total_credited_minor' => $lockedNote->total_credited_minor],
                $request
            );

            return $lockedNote->fresh(['items', 'invoice', 'issuer:id,name', 'approver:id,name']);
        });
    }

    /**
     * Updates only operational credited balance / status counters on original invoice and items without rewriting issued totals.
     *
     * @param  array<int, array<string, mixed>>  $itemsPayload
     */
    private function applyToOriginalInvoice(Invoice $invoice, CreditNote $creditNote, array $itemsPayload): void
    {
        $newCreditedMinor = min((int) $invoice->total_minor, (int) $invoice->credited_minor + (int) $creditNote->total_credited_minor);
        $newDocStatus = $newCreditedMinor >= (int) $invoice->total_minor ? 'fully_credited' : 'partially_credited';

        $invoice->forceFill([
            'credited_minor' => $newCreditedMinor,
            'document_status' => $newDocStatus,
        ])->save();

        foreach ($itemsPayload as $line) {
            /** @var InvoiceItem $invItem */
            $invItem = $line['invoice_item'];
            $invItem->forceFill([
                'credited_quantity' => min((int) $invItem->quantity, (int) $invItem->credited_quantity + (int) $line['quantity']),
                'credited_minor' => min((int) $invItem->line_total_minor, (int) $invItem->credited_minor + (int) $line['line_total_minor']),
            ])->save();
        }
    }

    private function pendingQuantityForItem(int $invoiceItemId): int
    {
        return (int) CreditNoteItem::withoutGlobalScopes()
            ->join('credit_notes', 'credit_notes.id', '=', 'credit_note_items.credit_note_id')
            ->where('credit_note_items.invoice_item_id', $invoiceItemId)
            ->where('credit_notes.status', 'pending_approval')
            ->sum('credit_note_items.quantity');
    }
}
