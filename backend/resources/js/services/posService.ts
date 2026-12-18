import { api } from '@/services/api';
import type { LocalizedText } from '@/types';

export type PosPaymentMethod = 'cash' | 'manual_card' | 'manual_other';
export type PosOrderType = 'dine_in' | 'takeaway';

export interface PosCatalogProduct {
    id: number;
    uuid: string;
    category_id: number;
    sku: string | null;
    name: LocalizedText;
    base_price_minor: number;
    is_available: boolean;
    prep_time_minutes: number | null;
    images?: Array<{ id: number; path: string; storage_path?: string; is_primary: boolean }>;
    variations?: Array<{
        id: number;
        name: LocalizedText;
        pricing_mode: 'override' | 'delta';
        price_minor: number | null;
        price_delta_minor: number | null;
        is_available: boolean;
    }>;
    extras?: Array<{
        id: number;
        name: LocalizedText;
        price_minor: number;
        max_quantity: number;
        is_available: boolean;
    }>;
    category?: { id: number; name: LocalizedText };
}

export interface PosCatalogResponse {
    restaurant: {
        uuid: string;
        name: string;
        currency_code: string;
        currency_minor_unit: number;
        default_locale: string;
    };
    settings: {
        tax_rate_bps: number;
        tax_inclusive: boolean;
        service_charge_bps: number;
        allow_dine_in: boolean;
        allow_takeaway: boolean;
        pos_require_open_register: boolean;
        pos_allow_partial_payment: boolean;
        pos_allow_takeaway_anonymous: boolean;
        pos_refund_requires_approval: boolean;
        pos_max_cashier_discount_bps: number;
    };
    categories: Array<{ id: number; name: LocalizedText; sort_order: number }>;
    products: PosCatalogProduct[];
}

export interface PosCartItemDraft {
    key: string;
    product_id: number;
    product_uuid: string;
    product_name: LocalizedText;
    variation_id: number | null;
    variation_name: LocalizedText | null;
    unit_price_minor: number;
    extras: Array<{ extra_id: number; name: LocalizedText; price_minor: number; quantity: number }>;
    quantity: number;
    notes: string;
}

export interface PosPreviewResponse {
    currency_code: string;
    currency_minor_unit: number;
    subtotal_minor: number;
    discount_minor: number;
    taxable_amount_minor: number;
    tax_rate_bps: number;
    tax_inclusive: boolean;
    tax_minor: number;
    service_charge_bps: number;
    service_charge_minor: number;
    total_minor: number;
}

export interface PosPaymentInput {
    method: PosPaymentMethod;
    amount_minor: number;
    received_minor?: number;
    currency_code?: string;
    external_reference?: string;
    notes?: string;
}

export interface PosReceiptPayload {
    receipt_type: string;
    restaurant: {
        uuid?: string;
        name?: string;
        address?: string | null;
        city?: string | null;
        phone?: string | null;
        tax_id_number?: string | null;
        commercial_register_number?: string | null;
    };
    order_uuid: string;
    order_number: string;
    tracking_token: string;
    created_at: string | null;
    cashier_name: string;
    order_type: string | null;
    table_label: string | null;
    customer_name: string;
    currency_code: string;
    currency_minor_unit: number;
    subtotal_minor: number;
    discount_minor: number;
    tax_inclusive: boolean;
    tax_rate_bps: number;
    tax_minor: number;
    service_charge_bps: number;
    service_charge_minor: number;
    total_minor: number;
    paid_minor: number;
    remaining_minor: number;
    change_due_minor: number;
    refunded_minor: number;
    payment_status: string | null;
    items: Array<{
        id: number;
        name: LocalizedText;
        variation: LocalizedText | null;
        extras: Array<{ id?: number; name: LocalizedText; quantity: number; total_minor?: number }>;
        quantity: number;
        unit_price_minor: number;
        extras_unit_minor: number;
        line_total_minor: number;
        notes: string | null;
    }>;
    payments: Array<{
        uuid: string;
        method: string;
        provider: string;
        status: string | null;
        amount_minor: number;
        received_minor: number;
        change_due_minor: number;
        refunded_minor: number;
        external_reference: string | null;
        paid_at: string | null;
        is_manual_settlement: boolean;
    }>;
}

export interface CashRegisterRecord {
    id: number;
    uuid: string;
    code: string;
    name: LocalizedText;
    location: string | null;
    is_active: boolean;
    requires_shift: boolean;
    open_session?: CashRegisterSessionRecord | null;
}

export interface CashRegisterSessionRecord {
    id: number;
    uuid: string;
    cash_register_id: number;
    opened_by: number;
    closed_by: number | null;
    status: 'open' | 'closed' | 'reconciled';
    currency_code: string;
    opening_balance_minor: number;
    expected_cash_minor: number;
    actual_cash_minor: number | null;
    cash_difference_minor: number | null;
    opened_at: string;
    closed_at: string | null;
    closing_note: string | null;
    cash_register?: { id: number; uuid: string; code: string; name: LocalizedText };
    opener?: { id: number; name: string; email?: string };
    closer?: { id: number; name: string; email?: string } | null;
}

export function formatPosMinor(minor: number, currencyCode = 'DZD', minorUnit = 2): string {
    const divisor = 10 ** Math.max(0, minorUnit);
    const val = (minor / divisor).toFixed(Math.max(0, minorUnit));
    return `${val} ${currencyCode}`;
}

export const posService = {
    async getCatalog(params: { category_id?: number; search?: string; available_only?: boolean } = {}): Promise<PosCatalogResponse> {
        const res = await api.get('/restaurant/pos/catalog', { params });
        return res.data.data;
    },

    async getTables(): Promise<any[]> {
        const res = await api.get('/restaurant/pos/tables');
        return res.data.data || [];
    },

    async getCustomers(search = ''): Promise<any[]> {
        const res = await api.get('/restaurant/pos/customers', { params: { search: search || undefined } });
        return res.data.data || [];
    },

    async createCustomer(payload: { name: string; phone: string; email?: string }): Promise<any> {
        const res = await api.post('/restaurant/pos/customers', payload);
        return res.data.data;
    },

    async preview(payload: Record<string, any>): Promise<PosPreviewResponse> {
        const res = await api.post('/restaurant/pos/preview', payload);
        return res.data.data;
    },

    async checkout(payload: Record<string, any>, idempotencyKey?: string): Promise<{ data: any; receipt: PosReceiptPayload }> {
        const res = await api.post('/restaurant/pos/checkout', payload, {
            headers: idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : undefined,
        });
        return { data: res.data.data, receipt: res.data.receipt };
    },

    async listOrders(params: Record<string, any> = {}): Promise<any> {
        const res = await api.get('/restaurant/pos/orders', { params });
        return res.data;
    },

    async getOrder(orderUuid: string): Promise<{ data: any; receipt: PosReceiptPayload }> {
        const res = await api.get(`/restaurant/pos/orders/${encodeURIComponent(orderUuid)}`);
        return { data: res.data.data, receipt: res.data.receipt };
    },

    async collectPayment(orderUuid: string, payload: { payments: PosPaymentInput[]; register_uuid?: string; register_session_uuid?: string }, idempotencyKey?: string): Promise<{ data: any; receipt: PosReceiptPayload }> {
        const res = await api.post(`/restaurant/pos/orders/${encodeURIComponent(orderUuid)}/payments`, payload, {
            headers: idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : undefined,
        });
        return { data: res.data.data, receipt: res.data.receipt };
    },

    async listHeldCarts(): Promise<any[]> {
        const res = await api.get('/restaurant/pos/held-carts');
        return res.data.data || [];
    },

    async holdCart(payload: { label: string; order_type: PosOrderType; table_id?: number | null; cart_payload: Record<string, any> }): Promise<any> {
        const res = await api.post('/restaurant/pos/held-carts', payload);
        return res.data.data;
    },

    async releaseHeldCart(heldUuid: string): Promise<void> {
        await api.delete(`/restaurant/pos/held-carts/${encodeURIComponent(heldUuid)}`);
    },

    async listRegisters(): Promise<CashRegisterRecord[]> {
        const res = await api.get('/restaurant/pos/registers');
        return res.data.data || [];
    },

    async createRegister(payload: { code: string; name: LocalizedText; location?: string; requires_shift?: boolean }): Promise<CashRegisterRecord> {
        const res = await api.post('/restaurant/pos/registers', payload);
        return res.data.data;
    },

    async openRegister(registerUuid: string, openingBalanceMinor: number, idempotencyKey?: string): Promise<CashRegisterSessionRecord> {
        const res = await api.post(
            `/restaurant/pos/registers/${encodeURIComponent(registerUuid)}/open`,
            { opening_balance_minor: openingBalanceMinor },
            { headers: idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : undefined }
        );
        return res.data.data;
    },

    async closeRegister(registerUuid: string, actualCashMinor: number, closingNote?: string): Promise<CashRegisterSessionRecord> {
        const res = await api.post(`/restaurant/pos/registers/${encodeURIComponent(registerUuid)}/close`, {
            actual_cash_minor: actualCashMinor,
            closing_note: closingNote,
        });
        return res.data.data;
    },

    async listSessions(): Promise<CashRegisterSessionRecord[]> {
        const res = await api.get('/restaurant/pos/register-sessions');
        return res.data.data || [];
    },

    async cashIn(sessionUuid: string, amountMinor: number, reason: string): Promise<any> {
        const res = await api.post(`/restaurant/pos/register-sessions/${encodeURIComponent(sessionUuid)}/cash-in`, {
            amount_minor: amountMinor,
            reason,
        });
        return res.data.data;
    },

    async cashOut(sessionUuid: string, amountMinor: number, reason: string): Promise<any> {
        const res = await api.post(`/restaurant/pos/register-sessions/${encodeURIComponent(sessionUuid)}/cash-out`, {
            amount_minor: amountMinor,
            reason,
        });
        return res.data.data;
    },

    async getSessionReport(sessionUuid: string): Promise<any> {
        const res = await api.get(`/restaurant/pos/register-sessions/${encodeURIComponent(sessionUuid)}/report`);
        return res.data.data;
    },

    async listRefunds(): Promise<any[]> {
        const res = await api.get('/restaurant/pos/refunds');
        return res.data.data || [];
    },

    async createRefund(orderUuid: string, payload: Record<string, any>, idempotencyKey?: string): Promise<any> {
        const res = await api.post(`/restaurant/pos/orders/${encodeURIComponent(orderUuid)}/refunds`, payload, {
            headers: idempotencyKey ? { 'Idempotency-Key': idempotencyKey } : undefined,
        });
        return res.data.data;
    },

    async approveRefund(refundUuid: string, registerSessionUuid?: string): Promise<any> {
        const res = await api.post(`/restaurant/pos/refunds/${encodeURIComponent(refundUuid)}/approve`, {
            register_session_uuid: registerSessionUuid || undefined,
        });
        return res.data.data;
    },

    async getDailyReport(date?: string): Promise<any> {
        const res = await api.get('/restaurant/pos/reports/daily', { params: { date: date || undefined } });
        return res.data.data;
    },
};
