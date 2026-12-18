import { api } from '@/services/api';
import type { LocalizedText } from '@/types';

export type InvoiceFormat = 'a4' | 'thermal_80mm' | 'thermal_58mm';
export type InvoiceType = 'commercial_invoice' | 'simplified_receipt';
export type CreditNoteType = 'full' | 'partial' | 'item';

export interface InvoiceItemRecord {
    id: number;
    invoice_id: number;
    order_item_id: number | null;
    product_name: LocalizedText;
    variation_name: LocalizedText | null;
    quantity: number;
    credited_quantity: number;
    unit_price_minor: number;
    unit_extras_minor: number;
    tax_rate_bps: number;
    tax_minor: number;
    line_total_minor: number;
    credited_minor: number;
}

export interface CreditNoteItemRecord {
    id: number;
    invoice_item_id: number | null;
    product_name: LocalizedText;
    variation_name: LocalizedText | null;
    quantity: number;
    unit_price_minor: number;
    tax_reversed_minor: number;
    line_total_minor: number;
}

export interface CreditNoteRecord {
    id: number;
    uuid: string;
    invoice_id: number;
    credit_note_number: string;
    original_invoice_number: string;
    credit_type: CreditNoteType;
    status: 'issued' | 'pending_approval';
    currency_code: string;
    currency_minor_unit: number;
    locale: string;
    subtotal_reversed_minor: number;
    tax_reversed_minor: number;
    service_reversed_minor: number;
    total_credited_minor: number;
    reason: string;
    issued_at: string;
    items?: CreditNoteItemRecord[];
    issuer?: { id: number; name: string } | null;
    approver?: { id: number; name: string } | null;
}

export interface CustomerInvoiceRecord {
    id: number;
    uuid: string;
    order_id: number;
    invoice_number: string;
    invoice_type: InvoiceType;
    document_status: 'issued' | 'partially_credited' | 'fully_credited';
    issued_at: string;
    currency_code: string;
    currency_minor_unit: number;
    locale: string;
    subtotal_minor: number;
    discount_minor: number;
    tax_minor: number;
    service_charge_minor: number;
    total_minor: number;
    paid_minor: number;
    remaining_minor: number;
    credited_minor: number;
    payment_method: string;
    payment_status: string;
    format_template: InvoiceFormat;
    pdf_hash_sha256: string | null;
    is_immutable: boolean;
    restaurant_snapshot: Record<string, unknown>;
    customer_snapshot: Record<string, unknown>;
    legal_snapshot: Record<string, unknown>;
    tax_breakdown: Record<string, unknown>;
    items?: InvoiceItemRecord[];
    credit_notes?: CreditNoteRecord[];
    order?: {
        id: number;
        uuid: string;
        order_number: string;
        order_type: string;
        status: string;
        table_label_snapshot: string | null;
    } | null;
}

export interface PaginatedResponse<T> {
    data: T[];
    current_page: number;
    last_page: number;
    total: number;
    per_page: number;
}

export function formatMoney(amountMinor: number, currencyCode = 'DZD', minorUnit = 2, locale = 'en'): string {
    const major = amountMinor / Math.pow(10, minorUnit);
    try {
        return new Intl.NumberFormat(locale, {
            style: 'currency',
            currency: currencyCode,
            minimumFractionDigits: minorUnit,
            maximumFractionDigits: minorUnit,
        }).format(major);
    } catch {
        return `${major.toFixed(minorUnit)} ${currencyCode}`;
    }
}

export function pickLocalized(text: LocalizedText | string | null | undefined, locale: string): string {
    if (!text) return '';
    if (typeof text === 'string') return text;
    return text[locale as keyof LocalizedText] || text.en || text.fr || text.ar || '';
}

export async function listInvoices(params?: { search?: string; document_status?: string; invoice_type?: string; page?: number }): Promise<PaginatedResponse<CustomerInvoiceRecord>> {
    const res = await api.get<PaginatedResponse<CustomerInvoiceRecord>>('/restaurant/invoices', { params });
    return res.data;
}

export async function fetchInvoice(idOrUuid: string | number): Promise<CustomerInvoiceRecord> {
    const res = await api.get<{ data: CustomerInvoiceRecord }>(`/restaurant/invoices/${idOrUuid}`);
    return res.data.data;
}

export async function issueInvoice(payload: {
    order_id?: number;
    order_uuid?: string;
    invoice_type?: InvoiceType;
    format_template?: InvoiceFormat;
    locale?: string;
    customer_tax_id?: string;
    customer_address?: string;
}): Promise<CustomerInvoiceRecord> {
    const res = await api.post<{ data: CustomerInvoiceRecord }>('/restaurant/invoices/issue', payload);
    return res.data.data;
}

export async function createCreditNote(
    invoiceIdOrUuid: string | number,
    payload: {
        credit_type: CreditNoteType;
        reason: string;
        amount_minor?: number;
        items?: Array<{ invoice_item_id: number; quantity: number }>;
        locale?: string;
    }
): Promise<CreditNoteRecord> {
    const res = await api.post<{ data: CreditNoteRecord }>(`/restaurant/invoices/${invoiceIdOrUuid}/credit-notes`, payload);
    return res.data.data;
}

export async function approveCreditNote(creditNoteIdOrUuid: string | number): Promise<CreditNoteRecord> {
    const res = await api.post<{ data: CreditNoteRecord }>(`/restaurant/credit-notes/${creditNoteIdOrUuid}/approve`);
    return res.data.data;
}

export async function downloadInvoicePdf(idOrUuid: string | number, format: InvoiceFormat, locale?: string): Promise<Blob> {
    const res = await api.get(`/restaurant/invoices/${idOrUuid}/pdf`, {
        params: { format, ...(locale ? { locale } : {}) },
        responseType: 'blob',
    });
    return res.data as Blob;
}

export async function downloadCreditNotePdf(idOrUuid: string | number, locale?: string): Promise<Blob> {
    const res = await api.get(`/restaurant/credit-notes/${idOrUuid}/pdf`, {
        params: locale ? { locale } : undefined,
        responseType: 'blob',
    });
    return res.data as Blob;
}

export function triggerBlobDownload(blob: Blob, filename: string): void {
    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}
