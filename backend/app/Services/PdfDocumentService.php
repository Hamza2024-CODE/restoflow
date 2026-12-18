<?php

namespace App\Services;

use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\PlatformInvoice;
use App\Support\CurrencyFormatter;
use Illuminate\Support\Facades\Storage;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * Multi-format Unicode & RTL PDF Generator using mPDF.
 * Supports: a4, thermal_80mm, thermal_58mm, credit_note, platform_invoice in AR (RTL), FR (LTR), EN (LTR).
 */
class PdfDocumentService
{
    public function __construct(
        private readonly QrMatrixEncoder $qrEncoder,
    ) {}

    /**
     * Render, store, and return binary bytes + metadata for a customer invoice in the chosen format.
     *
     * @return array{binary: string, filename: string, sha256: string, storage_path: string, mime: string}
     */
    public function renderCustomerInvoice(Invoice $invoice, string $format = 'a4', ?string $localeOverride = null): array
    {
        $invoice->loadMissing('items');

        $normalizedFormat = in_array($format, ['a4', 'thermal_80mm', 'thermal_58mm'], true) ? $format : 'a4';
        $locale = $this->resolveLocale($localeOverride ?: $invoice->locale ?: 'en');

        $qrPayload = implode('|', [
            'RESTOFLOW',
            $invoice->invoice_number,
            (string) $invoice->total_minor,
            $invoice->currency_code,
            $invoice->issued_at?->toIso8601String() ?? '',
        ]);

        $html = $normalizedFormat === 'a4'
            ? $this->buildA4CustomerInvoiceHtml($invoice, $locale, $qrPayload)
            : $this->buildThermalReceiptHtml($invoice, $locale, $normalizedFormat, $qrPayload);

        $binary = $this->compilePdf($html, $normalizedFormat, $locale, $invoice->invoice_number);
        $sha256 = hash('sha256', $binary);

        $year = $invoice->issued_at?->format('Y') ?? now()->format('Y');
        $storagePath = sprintf('private/invoices/%d/%s/%s_%s.pdf', $invoice->restaurant_id, $year, $invoice->uuid, $normalizedFormat);
        Storage::disk(config('restaurant_os.invoicing.pdf_disk', 'local'))->put($storagePath, $binary);

        if ($invoice->pdf_path !== $storagePath || $invoice->pdf_hash_sha256 !== $sha256 || $invoice->format_template !== $normalizedFormat) {
            $invoice->forceFill([
                'pdf_path' => $storagePath,
                'pdf_hash_sha256' => $sha256,
                'format_template' => $normalizedFormat,
            ])->save();
        }

        return [
            'binary' => $binary,
            'filename' => "{$invoice->invoice_number}_{$normalizedFormat}.pdf",
            'sha256' => $sha256,
            'storage_path' => $storagePath,
            'mime' => 'application/pdf',
        ];
    }

    /**
     * Render, store, and return binary PDF for an immutable credit note.
     *
     * @return array{binary: string, filename: string, sha256: string, storage_path: string, mime: string}
     */
    public function renderCreditNote(CreditNote $creditNote, ?string $localeOverride = null): array
    {
        $creditNote->loadMissing(['items', 'invoice']);
        $locale = $this->resolveLocale($localeOverride ?: $creditNote->locale ?: 'en');

        $qrPayload = implode('|', [
            'RESTOFLOW-CN',
            $creditNote->credit_note_number,
            $creditNote->original_invoice_number,
            (string) $creditNote->total_credited_minor,
            $creditNote->currency_code,
        ]);

        $html = $this->buildCreditNoteHtml($creditNote, $locale, $qrPayload);
        $binary = $this->compilePdf($html, 'credit_note', $locale, $creditNote->credit_note_number);
        $sha256 = hash('sha256', $binary);

        $year = $creditNote->issued_at?->format('Y') ?? now()->format('Y');
        $storagePath = sprintf('private/credit-notes/%d/%s/%s.pdf', $creditNote->restaurant_id, $year, $creditNote->uuid);
        Storage::disk(config('restaurant_os.invoicing.pdf_disk', 'local'))->put($storagePath, $binary);

        if ($creditNote->pdf_path !== $storagePath || $creditNote->pdf_hash_sha256 !== $sha256) {
            $creditNote->forceFill([
                'pdf_path' => $storagePath,
                'pdf_hash_sha256' => $sha256,
            ])->save();
        }

        return [
            'binary' => $binary,
            'filename' => "{$creditNote->credit_note_number}.pdf",
            'sha256' => $sha256,
            'storage_path' => $storagePath,
            'mime' => 'application/pdf',
        ];
    }

    /**
     * Render, store, and return binary PDF for a B2B SaaS Platform Subscription Invoice.
     *
     * @return array{binary: string, filename: string, sha256: string, storage_path: string, mime: string}
     */
    public function renderPlatformInvoice(PlatformInvoice $platformInvoice, ?string $localeOverride = null): array
    {
        $locale = $this->resolveLocale($localeOverride ?: $platformInvoice->locale ?: 'en');

        $qrPayload = implode('|', [
            'RESTOFLOW-BILLING',
            $platformInvoice->invoice_number,
            (string) $platformInvoice->total_minor,
            $platformInvoice->currency_code,
        ]);

        $html = $this->buildPlatformInvoiceHtml($platformInvoice, $locale, $qrPayload);
        $binary = $this->compilePdf($html, 'platform_invoice', $locale, $platformInvoice->invoice_number);
        $sha256 = hash('sha256', $binary);

        $year = $platformInvoice->issued_at?->format('Y') ?? now()->format('Y');
        $storagePath = sprintf('private/platform-invoices/%d/%s/%s.pdf', $platformInvoice->restaurant_id, $year, $platformInvoice->uuid);
        Storage::disk(config('restaurant_os.invoicing.pdf_disk', 'local'))->put($storagePath, $binary);

        if ($platformInvoice->pdf_path !== $storagePath || $platformInvoice->pdf_hash_sha256 !== $sha256) {
            $platformInvoice->forceFill([
                'pdf_path' => $storagePath,
                'pdf_hash_sha256' => $sha256,
            ])->save();
        }

        return [
            'binary' => $binary,
            'filename' => "{$platformInvoice->invoice_number}.pdf",
            'sha256' => $sha256,
            'storage_path' => $storagePath,
            'mime' => 'application/pdf',
        ];
    }

    private function compilePdf(string $html, string $format, string $locale, string $documentTitle): string
    {
        $tempDir = storage_path('app/mpdf-temp');
        if (! is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $isRtl = $locale === 'ar';
        $fontFamily = $isRtl ? 'xbriyaz' : 'dejavusans';

        $pageConfig = match ($format) {
            'thermal_80mm' => [
                'format' => [80, 297],
                'margin_left' => 4,
                'margin_right' => 4,
                'margin_top' => 5,
                'margin_bottom' => 5,
            ],
            'thermal_58mm' => [
                'format' => [58, 297],
                'margin_left' => 3,
                'margin_right' => 3,
                'margin_top' => 4,
                'margin_bottom' => 4,
            ],
            default => [
                'format' => 'A4',
                'margin_left' => 14,
                'margin_right' => 14,
                'margin_top' => 22,
                'margin_bottom' => 18,
                'margin_header' => 7,
                'margin_footer' => 7,
            ],
        };

        $mpdf = new Mpdf(array_merge([
            'mode' => 'utf-8',
            'tempDir' => $tempDir,
            'default_font' => $fontFamily,
            'autoScriptToLang' => true,
            'autoLangToFont' => true,
            'biDirectional' => true,
        ], $pageConfig));

        $mpdf->SetTitle($documentTitle);
        $mpdf->SetDirectionality($isRtl ? 'rtl' : 'ltr');

        if (! str_starts_with($format, 'thermal_')) {
            $dir = $isRtl ? 'rtl' : 'ltr';
            $align = $isRtl ? 'left' : 'right';
            $pageLabel = $this->t($locale, 'page');
            $mpdf->SetHTMLHeader('<div style="direction:'.$dir.';font-size:8pt;color:#64748B;border-bottom:1px solid #E2E8F0;padding-bottom:4px;text-align:'.$align.';">'.e($documentTitle).'</div>');
            $mpdf->SetHTMLFooter('<div style="direction:'.$dir.';font-size:8pt;color:#64748B;border-top:1px solid #E2E8F0;padding-top:4px;text-align:'.$align.';">'.e($pageLabel).' {PAGENO} / {nbpg}</div>');
        }

        $mpdf->WriteHTML($html);

        return $mpdf->Output('', Destination::STRING_RETURN);
    }

    private function buildA4CustomerInvoiceHtml(Invoice $invoice, string $locale, string $qrPayload): string
    {
        $isRtl = $locale === 'ar';
        $dir = $isRtl ? 'rtl' : 'ltr';
        $alignStart = $isRtl ? 'right' : 'left';
        $alignEnd = $isRtl ? 'left' : 'right';

        $rest = $invoice->restaurant_snapshot ?? [];
        $legal = $invoice->legal_snapshot ?? [];
        $cust = $invoice->customer_snapshot ?? [];
        $minorUnit = (int) ($invoice->currency_minor_unit ?: 2);
        $qrPng = base64_encode($this->qrEncoder->toPng($qrPayload, 160, 2));

        $rowsHtml = '';
        foreach ($invoice->items as $item) {
            $name = $this->localizedMap($item->product_name, $locale);
            $var = $item->variation_name ? ' ('.$this->localizedMap($item->variation_name, $locale).')' : '';
            $unit = CurrencyFormatter::formatMinor((int) $item->unit_price_minor + (int) ($item->unit_extras_minor ?? 0), $invoice->currency_code, $minorUnit, $locale);
            $lineTotal = CurrencyFormatter::formatMinor((int) $item->line_total_minor, $invoice->currency_code, $minorUnit, $locale);
            $rowsHtml .= '<tr>'
                .'<td style="padding:7px;border-bottom:1px solid #E2E8F0;text-align:'.$alignStart.';">'.e($name.$var).'</td>'
                .'<td style="padding:7px;border-bottom:1px solid #E2E8F0;text-align:center;">'.(int) $item->quantity.'</td>'
                .'<td style="padding:7px;border-bottom:1px solid #E2E8F0;text-align:'.$alignEnd.';">'.e($unit).'</td>'
                .'<td style="padding:7px;border-bottom:1px solid #E2E8F0;text-align:'.$alignEnd.';">'.e($lineTotal).'</td>'
                .'</tr>';
        }

        $legalBits = array_filter([
            ! empty($legal['commercial_register_number']) ? 'RC: '.$legal['commercial_register_number'] : null,
            ! empty($legal['tax_id_number']) ? 'NIF: '.$legal['tax_id_number'] : null,
            ! empty($legal['statistical_id_nis']) ? 'NIS: '.$legal['statistical_id_nis'] : null,
            ! empty($legal['tax_article_number']) ? 'AI: '.$legal['tax_article_number'] : null,
            ! empty($legal['share_capital_text']) ? $legal['share_capital_text'] : null,
        ]);

        return $this->wrapHtml($dir, $isRtl, '
            <table width="100%" style="border-collapse:collapse;margin-bottom:14px;">
                <tr>
                    <td style="width:65%;vertical-align:top;text-align:'.$alignStart.';">
                        <div style="font-size:15pt;font-weight:bold;color:#0F172A;">'.e((string) ($rest['legal_name'] ?? $rest['name'] ?? '')).'</div>
                        <div style="font-size:9pt;color:#475569;margin-top:3px;">'.e((string) ($rest['address_line'] ?? '')).' '.e((string) ($rest['city'] ?? '')).'</div>
                        <div style="font-size:8.5pt;color:#475569;">'.e((string) ($rest['phone'] ?? '')).' | '.e((string) ($rest['email'] ?? '')).'</div>
                        <div style="font-size:8pt;color:#64748B;margin-top:4px;">'.e(implode(' | ', $legalBits)).'</div>
                    </td>
                    <td style="width:35%;vertical-align:top;text-align:'.$alignEnd.';">
                        <div style="font-size:13pt;font-weight:bold;color:#1D4ED8;">'.e($this->t($locale, $invoice->invoice_type === 'simplified_receipt' ? 'receipt_title' : 'invoice_title')).'</div>
                        <div style="font-size:10pt;font-weight:bold;color:#0F172A;margin-top:4px;">'.e($invoice->invoice_number).'</div>
                        <div style="font-size:8.5pt;color:#475569;">'.e($this->t($locale, 'date')).': '.e($invoice->issued_at?->format('Y-m-d H:i') ?? '').'</div>
                        <div style="font-size:8.5pt;color:#475569;">'.e($this->t($locale, 'order_ref')).': '.e((string) ($cust['order_number'] ?? '')).'</div>
                    </td>
                </tr>
            </table>
            <div style="background:#F8FAFC;border:1px solid #E2E8F0;padding:8px 10px;margin-bottom:14px;font-size:9pt;text-align:'.$alignStart.';">
                <strong>'.e($this->t($locale, 'customer')).':</strong> '.e((string) ($cust['name'] ?? '')).'
                '.(! empty($cust['phone']) ? ' | '.e((string) $cust['phone']) : '').'
                '.(! empty($cust['table_label']) ? ' | '.e($this->t($locale, 'table')).': '.e((string) $cust['table_label']) : '').'
            </div>
            <table width="100%" style="border-collapse:collapse;font-size:9pt;">
                <thead>
                    <tr style="background:#0F172A;color:#FFFFFF;">
                        <th style="padding:8px;background:#0F172A;color:#FFFFFF;text-align:'.$alignStart.';">'.e($this->t($locale, 'item')).'</th>
                        <th style="padding:8px;background:#0F172A;color:#FFFFFF;text-align:center;">'.e($this->t($locale, 'qty')).'</th>
                        <th style="padding:8px;background:#0F172A;color:#FFFFFF;text-align:'.$alignEnd.';">'.e($this->t($locale, 'unit_price')).'</th>
                        <th style="padding:8px;background:#0F172A;color:#FFFFFF;text-align:'.$alignEnd.';">'.e($this->t($locale, 'line_total')).'</th>
                    </tr>
                </thead>
                <tbody>'.$rowsHtml.'</tbody>
            </table>
            <table width="100%" style="border-collapse:collapse;margin-top:16px;">
                <tr>
                    <td style="width:40%;vertical-align:top;text-align:'.$alignStart.';">
                        <img src="data:image/png;base64,'.$qrPng.'" width="82" height="82" alt="QR" />
                        <div style="font-size:7.5pt;color:#64748B;margin-top:4px;">'.e((string) ($legal['template_notice'] ?? '')).'</div>
                    </td>
                    <td style="width:60%;vertical-align:top;">
                        <table width="100%" style="border-collapse:collapse;font-size:9.5pt;">
                            <tr><td style="padding:4px 0;color:#475569;">'.e($this->t($locale, 'subtotal')).'</td><td style="text-align:'.$alignEnd.';">'.e(CurrencyFormatter::formatMinor((int) $invoice->subtotal_minor, $invoice->currency_code, $minorUnit, $locale)).'</td></tr>
                            <tr><td style="padding:4px 0;color:#475569;">'.e($this->t($locale, 'discount')).'</td><td style="text-align:'.$alignEnd.';">-'.e(CurrencyFormatter::formatMinor((int) $invoice->discount_minor, $invoice->currency_code, $minorUnit, $locale)).'</td></tr>
                            <tr><td style="padding:4px 0;color:#475569;">'.e($this->t($locale, 'tax')).'</td><td style="text-align:'.$alignEnd.';">'.e(CurrencyFormatter::formatMinor((int) $invoice->tax_minor, $invoice->currency_code, $minorUnit, $locale)).'</td></tr>
                            <tr><td style="padding:4px 0;color:#475569;">'.e($this->t($locale, 'service_charge')).'</td><td style="text-align:'.$alignEnd.';">'.e(CurrencyFormatter::formatMinor((int) $invoice->service_charge_minor, $invoice->currency_code, $minorUnit, $locale)).'</td></tr>
                            <tr style="border-top:2px solid #0F172A;font-weight:bold;font-size:11pt;"><td style="padding:7px 0;">'.e($this->t($locale, 'total')).'</td><td style="padding:7px 0;text-align:'.$alignEnd.';">'.e(CurrencyFormatter::formatMinor((int) $invoice->total_minor, $invoice->currency_code, $minorUnit, $locale)).'</td></tr>
                            <tr><td style="padding:3px 0;color:#059669;">'.e($this->t($locale, 'paid')).'</td><td style="text-align:'.$alignEnd.';color:#059669;">'.e(CurrencyFormatter::formatMinor((int) $invoice->paid_minor, $invoice->currency_code, $minorUnit, $locale)).'</td></tr>
                        </table>
                    </td>
                </tr>
            </table>
            '.(! empty($legal['footer_text']) ? '<div style="margin-top:16px;font-size:8pt;color:#64748B;border-top:1px dashed #CBD5E1;padding-top:6px;text-align:center;">'.e((string) $legal['footer_text']).'</div>' : '').'
        ');
    }

    private function buildThermalReceiptHtml(Invoice $invoice, string $locale, string $format, string $qrPayload): string
    {
        $isRtl = $locale === 'ar';
        $dir = $isRtl ? 'rtl' : 'ltr';
        $alignStart = $isRtl ? 'right' : 'left';
        $alignEnd = $isRtl ? 'left' : 'right';
        $baseFontSize = $format === 'thermal_58mm' ? '7.5pt' : '8.5pt';

        $rest = $invoice->restaurant_snapshot ?? [];
        $cust = $invoice->customer_snapshot ?? [];
        $legal = $invoice->legal_snapshot ?? [];
        $minorUnit = (int) ($invoice->currency_minor_unit ?: 2);
        $qrPng = base64_encode($this->qrEncoder->toPng($qrPayload, 110, 2));

        $lines = '';
        foreach ($invoice->items as $item) {
            $name = $this->localizedMap($item->product_name, $locale);
            $lineTotal = CurrencyFormatter::formatMinor((int) $item->line_total_minor, $invoice->currency_code, $minorUnit, $locale);
            $lines .= '<tr>'
                .'<td style="padding:2px 0;vertical-align:top;word-break:break-word;text-align:'.$alignStart.';">'.(int) $item->quantity.'x '.e($name).'</td>'
                .'<td style="padding:2px 0;vertical-align:top;white-space:nowrap;text-align:'.$alignEnd.';">'.e($lineTotal).'</td>'
                .'</tr>';
        }

        return $this->wrapHtml($dir, $isRtl, '
            <div style="font-size:'.$baseFontSize.';line-height:1.35;">
                <div style="text-align:center;font-weight:bold;font-size:10pt;">'.e((string) ($rest['name'] ?? '')).'</div>
                <div style="text-align:center;font-size:7pt;color:#475569;">'.e((string) ($rest['address_line'] ?? '')).' '.e((string) ($rest['phone'] ?? '')).'</div>
                <div style="border-top:1px dashed #0F172A;margin:5px 0;"></div>
                <div><strong>'.e($this->t($locale, 'receipt_title')).':</strong> '.e($invoice->invoice_number).'</div>
                <div>'.e($this->t($locale, 'date')).': '.e($invoice->issued_at?->format('Y-m-d H:i') ?? '').'</div>
                <div>'.e($this->t($locale, 'customer')).': '.e((string) ($cust['name'] ?? '')).'</div>
                <div style="border-top:1px dashed #0F172A;margin:5px 0;"></div>
                <table width="100%" style="border-collapse:collapse;font-size:'.$baseFontSize.';">'.$lines.'</table>
                <div style="border-top:1px dashed #0F172A;margin:5px 0;"></div>
                <table width="100%" style="border-collapse:collapse;font-size:'.$baseFontSize.';">
                    <tr><td>'.e($this->t($locale, 'subtotal')).'</td><td style="text-align:'.$alignEnd.';">'.e(CurrencyFormatter::formatMinor((int) $invoice->subtotal_minor, $invoice->currency_code, $minorUnit, $locale)).'</td></tr>
                    <tr><td>'.e($this->t($locale, 'tax')).'</td><td style="text-align:'.$alignEnd.';">'.e(CurrencyFormatter::formatMinor((int) $invoice->tax_minor, $invoice->currency_code, $minorUnit, $locale)).'</td></tr>
                    <tr style="font-weight:bold;font-size:9.5pt;"><td>'.e($this->t($locale, 'total')).'</td><td style="text-align:'.$alignEnd.';">'.e(CurrencyFormatter::formatMinor((int) $invoice->total_minor, $invoice->currency_code, $minorUnit, $locale)).'</td></tr>
                </table>
                <div style="text-align:center;margin-top:8px;"><img src="data:image/png;base64,'.$qrPng.'" width="70" height="70" alt="QR" /></div>
                '.(! empty($legal['footer_text']) ? '<div style="text-align:center;font-size:7pt;margin-top:4px;">'.e((string) $legal['footer_text']).'</div>' : '').'
            </div>
        ');
    }

    private function buildCreditNoteHtml(CreditNote $note, string $locale, string $qrPayload): string
    {
        $isRtl = $locale === 'ar';
        $dir = $isRtl ? 'rtl' : 'ltr';
        $alignStart = $isRtl ? 'right' : 'left';
        $alignEnd = $isRtl ? 'left' : 'right';

        $rest = $note->restaurant_snapshot ?? [];
        $cust = $note->customer_snapshot ?? [];
        $minorUnit = (int) ($note->currency_minor_unit ?: 2);
        $qrPng = base64_encode($this->qrEncoder->toPng($qrPayload, 140, 2));

        $rows = '';
        foreach ($note->items as $item) {
            $name = $this->localizedMap($item->product_name, $locale);
            $lineTotal = CurrencyFormatter::formatMinor((int) $item->line_total_minor, $note->currency_code, $minorUnit, $locale);
            $rows .= '<tr>'
                .'<td style="padding:6px;border-bottom:1px solid #E2E8F0;text-align:'.$alignStart.';">'.e($name).'</td>'
                .'<td style="padding:6px;border-bottom:1px solid #E2E8F0;text-align:center;">'.(int) $item->quantity.'</td>'
                .'<td style="padding:6px;border-bottom:1px solid #E2E8F0;text-align:'.$alignEnd.';">-'.e($lineTotal).'</td>'
                .'</tr>';
        }

        return $this->wrapHtml($dir, $isRtl, '
            <div style="border-bottom:2px solid #DC2626;padding-bottom:10px;margin-bottom:14px;">
                <div style="font-size:14pt;font-weight:bold;color:#DC2626;">'.e($this->t($locale, 'credit_note_title')).' — '.e($note->credit_note_number).'</div>
                <div style="font-size:9.5pt;color:#0F172A;margin-top:4px;">'.e((string) ($rest['legal_name'] ?? $rest['name'] ?? '')).'</div>
                <div style="font-size:8.5pt;color:#475569;">'.e($this->t($locale, 'original_invoice')).': <strong>'.e($note->original_invoice_number).'</strong> | '.e($this->t($locale, 'date')).': '.e($note->issued_at?->format('Y-m-d H:i') ?? '').'</div>
            </div>
            <div style="background:#FEF2F2;border:1px solid #FECACA;padding:8px;margin-bottom:14px;font-size:9pt;">
                <div><strong>'.e($this->t($locale, 'customer')).':</strong> '.e((string) ($cust['name'] ?? '')).'</div>
                <div style="margin-top:3px;"><strong>'.e($this->t($locale, 'reason')).':</strong> '.e($note->reason).'</div>
            </div>
            '.($rows !== '' ? '<table width="100%" style="border-collapse:collapse;font-size:9pt;margin-bottom:14px;"><thead><tr style="background:#0F172A;color:#FFFFFF;"><th style="padding:7px;background:#0F172A;color:#FFFFFF;text-align:'.$alignStart.';">'.e($this->t($locale, 'item')).'</th><th style="padding:7px;background:#0F172A;color:#FFFFFF;text-align:center;">'.e($this->t($locale, 'qty')).'</th><th style="padding:7px;background:#0F172A;color:#FFFFFF;text-align:'.$alignEnd.';">'.e($this->t($locale, 'line_total')).'</th></tr></thead><tbody>'.$rows.'</tbody></table>' : '').'
            <table width="100%" style="border-collapse:collapse;">
                <tr>
                    <td style="width:35%;"><img src="data:image/png;base64,'.$qrPng.'" width="78" height="78" alt="QR" /></td>
                    <td style="width:65%;">
                        <table width="100%" style="border-collapse:collapse;font-size:9.5pt;">
                            <tr><td>'.e($this->t($locale, 'subtotal')).'</td><td style="text-align:'.$alignEnd.';">-'.e(CurrencyFormatter::formatMinor((int) $note->subtotal_reversed_minor, $note->currency_code, $minorUnit, $locale)).'</td></tr>
                            <tr><td>'.e($this->t($locale, 'tax')).'</td><td style="text-align:'.$alignEnd.';">-'.e(CurrencyFormatter::formatMinor((int) $note->tax_reversed_minor, $note->currency_code, $minorUnit, $locale)).'</td></tr>
                            <tr style="border-top:2px solid #DC2626;font-weight:bold;color:#DC2626;"><td>'.e($this->t($locale, 'credited_total')).'</td><td style="text-align:'.$alignEnd.';">-'.e(CurrencyFormatter::formatMinor((int) $note->total_credited_minor, $note->currency_code, $minorUnit, $locale)).'</td></tr>
                        </table>
                    </td>
                </tr>
            </table>
        ');
    }

    private function buildPlatformInvoiceHtml(PlatformInvoice $platInvoice, string $locale, string $qrPayload): string
    {
        $isRtl = $locale === 'ar';
        $dir = $isRtl ? 'rtl' : 'ltr';
        $alignStart = $isRtl ? 'right' : 'left';
        $alignEnd = $isRtl ? 'left' : 'right';

        $issuer = $platInvoice->issuer_snapshot ?? [];
        $sub = $platInvoice->subscriber_snapshot ?? [];
        $plan = $platInvoice->plan_snapshot ?? [];
        $minorUnit = (int) ($platInvoice->currency_minor_unit ?: 2);
        $planName = is_array($plan['name'] ?? null) ? $this->localizedMap($plan['name'], $locale) : (string) ($plan['name'] ?? $plan['code'] ?? 'Subscription');
        $qrPng = base64_encode($this->qrEncoder->toPng($qrPayload, 140, 2));

        return $this->wrapHtml($dir, $isRtl, '
            <table width="100%" style="border-collapse:collapse;margin-bottom:14px;">
                <tr>
                    <td style="vertical-align:top;text-align:'.$alignStart.';">
                        <div style="font-size:15pt;font-weight:bold;color:#0F172A;">'.e((string) ($issuer['legal_name'] ?? 'RestoFlow SaaS')).'</div>
                        <div style="font-size:8.5pt;color:#475569;">'.e((string) ($issuer['address'] ?? '')).'</div>
                        <div style="font-size:8pt;color:#64748B;">'.e((string) ($issuer['commercial_register'] ?? '')).' | '.e((string) ($issuer['tax_id'] ?? '')).'</div>
                    </td>
                    <td style="vertical-align:top;text-align:'.$alignEnd.';">
                        <div style="font-size:13pt;font-weight:bold;color:#1D4ED8;">'.e($this->t($locale, 'platform_invoice_title')).'</div>
                        <div style="font-size:10pt;font-weight:bold;">'.e($platInvoice->invoice_number).'</div>
                        <div style="font-size:8.5pt;color:#475569;">'.e($this->t($locale, 'date')).': '.e($platInvoice->issued_at?->format('Y-m-d') ?? '').'</div>
                    </td>
                </tr>
            </table>
            <div style="background:#F8FAFC;border:1px solid #E2E8F0;padding:10px;margin-bottom:14px;font-size:9pt;">
                <strong>'.e($this->t($locale, 'subscriber')).':</strong> '.e((string) ($sub['legal_name'] ?? $sub['name'] ?? '')).'
                '.(! empty($sub['email']) ? ' ('.e((string) $sub['email']).')' : '').'
            </div>
            <table width="100%" style="border-collapse:collapse;font-size:9pt;margin-bottom:16px;">
                <thead>
                    <tr style="background:#0F172A;color:#FFFFFF;">
                        <th style="padding:8px;background:#0F172A;color:#FFFFFF;text-align:'.$alignStart.';">'.e($this->t($locale, 'item')).'</th>
                        <th style="padding:8px;background:#0F172A;color:#FFFFFF;text-align:'.$alignEnd.';">'.e($this->t($locale, 'line_total')).'</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td style="padding:8px;border-bottom:1px solid #E2E8F0;">'.e($planName).' ('.e((string) ($plan['billing_cycle'] ?? 'monthly')).')</td>
                        <td style="padding:8px;border-bottom:1px solid #E2E8F0;text-align:'.$alignEnd.';">'.e(CurrencyFormatter::formatMinor((int) $platInvoice->subtotal_minor, $platInvoice->currency_code, $minorUnit, $locale)).'</td>
                    </tr>
                </tbody>
            </table>
            <table width="100%" style="border-collapse:collapse;">
                <tr>
                    <td style="width:40%;"><img src="data:image/png;base64,'.$qrPng.'" width="78" height="78" alt="QR" /></td>
                    <td style="width:60%;">
                        <table width="100%" style="border-collapse:collapse;font-size:9.5pt;">
                            <tr><td>'.e($this->t($locale, 'subtotal')).'</td><td style="text-align:'.$alignEnd.';">'.e(CurrencyFormatter::formatMinor((int) $platInvoice->subtotal_minor, $platInvoice->currency_code, $minorUnit, $locale)).'</td></tr>
                            <tr><td>'.e($this->t($locale, 'tax')).'</td><td style="text-align:'.$alignEnd.';">'.e(CurrencyFormatter::formatMinor((int) $platInvoice->tax_minor, $platInvoice->currency_code, $minorUnit, $locale)).'</td></tr>
                            <tr style="border-top:2px solid #0F172A;font-weight:bold;"><td>'.e($this->t($locale, 'total')).'</td><td style="text-align:'.$alignEnd.';">'.e(CurrencyFormatter::formatMinor((int) $platInvoice->total_minor, $platInvoice->currency_code, $minorUnit, $locale)).'</td></tr>
                        </table>
                    </td>
                </tr>
            </table>
        ');
    }

    private function wrapHtml(string $dir, bool $isRtl, string $body): string
    {
        $font = $isRtl ? 'xbriyaz, dejavusans, sans-serif' : 'dejavusans, sans-serif';

        return '<!DOCTYPE html><html dir="'.$dir.'"><head><meta charset="utf-8"><style>body{font-family:'.$font.';color:#0F172A;direction:'.$dir.';}</style></head><body>'.$body.'</body></html>';
    }

    private function resolveLocale(string $candidate): string
    {
        return in_array($candidate, ['en', 'fr', 'ar'], true) ? $candidate : 'en';
    }

    /**
     * @param  array<string, string>|string|null  $map
     */
    private function localizedMap(array|string|null $map, string $locale): string
    {
        if (is_string($map)) {
            return $map;
        }
        if (! is_array($map)) {
            return '';
        }

        return (string) ($map[$locale] ?? $map['en'] ?? $map['fr'] ?? $map['ar'] ?? reset($map) ?? '');
    }

    private function t(string $locale, string $key): string
    {
        $dict = [
            'en' => [
                'invoice_title' => 'Commercial Invoice',
                'receipt_title' => 'Sales Receipt',
                'credit_note_title' => 'Credit Note',
                'platform_invoice_title' => 'Subscription Invoice',
                'original_invoice' => 'Original Invoice',
                'date' => 'Issued Date',
                'order_ref' => 'Order Ref',
                'customer' => 'Customer',
                'subscriber' => 'Subscriber',
                'table' => 'Table',
                'item' => 'Item',
                'qty' => 'Qty',
                'unit_price' => 'Unit Price',
                'line_total' => 'Amount',
                'subtotal' => 'Subtotal',
                'discount' => 'Discount',
                'tax' => 'Tax (VAT)',
                'service_charge' => 'Service Charge',
                'total' => 'Total Due',
                'credited_total' => 'Total Credited',
                'paid' => 'Paid',
                'reason' => 'Reason',
                'page' => 'Page',
            ],
            'fr' => [
                'invoice_title' => 'Facture Commerciale',
                'receipt_title' => 'Ticket de Caisse',
                'credit_note_title' => 'Avoir / Note de Credit',
                'platform_invoice_title' => 'Facture Abonnement SaaS',
                'original_invoice' => 'Facture d origine',
                'date' => 'Date d emission',
                'order_ref' => 'Commande',
                'customer' => 'Client',
                'subscriber' => 'Abonne',
                'table' => 'Table',
                'item' => 'Article',
                'qty' => 'Qte',
                'unit_price' => 'Prix U.',
                'line_total' => 'Montant',
                'subtotal' => 'Sous-total',
                'discount' => 'Remise',
                'tax' => 'TVA',
                'service_charge' => 'Service',
                'total' => 'Total TTC',
                'credited_total' => 'Total Credite',
                'paid' => 'Paye',
                'reason' => 'Motif',
                'page' => 'Page',
            ],
            'ar' => [
                'invoice_title' => 'فاتورة تجارية',
                'receipt_title' => 'إيصال استهلاك',
                'credit_note_title' => 'إشعار دائن / تصحيح فاتورة',
                'platform_invoice_title' => 'فاتورة اشتراك المنصة',
                'original_invoice' => 'الفاتورة الأصلية',
                'date' => 'تاريخ الإصدار',
                'order_ref' => 'مرجع الطلب',
                'customer' => 'الزبون',
                'subscriber' => 'المشترك',
                'table' => 'الطاولة',
                'item' => 'الصنف',
                'qty' => 'الكمية',
                'unit_price' => 'سعر الوحدة',
                'line_total' => 'المبلغ',
                'subtotal' => 'المجموع الفرعي',
                'discount' => 'الخصم',
                'tax' => 'الضريبة',
                'service_charge' => 'رسوم الخدمة',
                'total' => 'المجموع الإجمالي',
                'credited_total' => 'إجمالي الإشعار الدائن',
                'paid' => 'المدفوع',
                'reason' => 'سبب التصحيح',
                'page' => 'صفحة',
            ],
        ];

        return $dict[$locale][$key] ?? $dict['en'][$key] ?? $key;
    }
}
