import { api } from '@/services/api';
import type { LocalizedText } from '@/types';
import type { PaginatedResponse } from '@/services/invoiceService';

export type BillingCycleType = 'monthly' | 'yearly';
export type GatewayCode = 'sandbox_test' | 'manual_transfer' | 'chargily_v2';

export interface GatewayCatalogEntry {
    code: GatewayCode;
    status: 'sandbox' | 'manual' | 'live' | 'pending_credentials';
    supports_automated_checkout: boolean;
}

export interface SubscriptionPlanRecord {
    id: number;
    code: string;
    name: LocalizedText;
    description: LocalizedText;
    price_monthly_minor: number;
    price_yearly_minor: number;
    currency_code: string;
    trial_days: number;
    max_menus: number;
    max_products: number;
    max_staff: number;
    max_tables: number;
    features: Record<string, boolean>;
    is_featured: boolean;
    sort_order: number;
}

export interface SubscriptionRecord {
    id: number;
    uuid: string;
    plan_id: number;
    pending_plan_id: number | null;
    status: 'trial' | 'pending' | 'approved' | 'active' | 'past_due' | 'grace_period' | 'suspended' | 'cancelled' | 'expired';
    billing_cycle: BillingCycleType;
    pending_billing_cycle: BillingCycleType | null;
    scheduled_change_at: string | null;
    price_minor: number;
    currency_code: string;
    starts_at: string | null;
    ends_at: string | null;
    grace_ends_at: string | null;
    trial_ends_at: string | null;
    next_billing_at: string | null;
    auto_renew: boolean;
    plan?: SubscriptionPlanRecord | null;
    pending_plan?: SubscriptionPlanRecord | null;
    events?: Array<{
        id: number;
        event_type: string;
        from_status: string | null;
        to_status: string | null;
        occurred_at: string;
    }>;
}

export interface PlatformInvoiceRecord {
    id: number;
    uuid: string;
    invoice_number: string;
    status: string;
    currency_code: string;
    currency_minor_unit: number;
    subtotal_minor: number;
    tax_minor: number;
    total_minor: number;
    paid_minor: number;
    remaining_minor: number;
    issued_at: string;
    due_at: string | null;
    paid_at: string | null;
    plan_snapshot: Record<string, unknown>;
}

export interface BillingCycleRecord {
    id: number;
    uuid: string;
    billing_cycle: BillingCycleType;
    period_start: string;
    period_end: string;
    status: string;
    total_minor: number;
    currency_code: string;
    plan?: { id: number; code: string; name: LocalizedText } | null;
    platform_invoice?: { invoice_number: string; status: string } | null;
}

export interface SubscriptionPaymentRecord {
    id: number;
    uuid: string;
    amount_minor: number;
    currency_code: string;
    payment_method: string;
    gateway_provider: string | null;
    gateway_transaction_id: string | null;
    reference_number: string | null;
    status: string;
    submitted_at: string;
}

export interface BillingOverviewPayload {
    subscription: SubscriptionRecord | null;
    limits: { max_menus: number; max_products: number; max_staff: number; max_tables: number };
    usage: { menus: number; products: number; staff: number; tables: number };
    gateways: GatewayCatalogEntry[];
}

export async function fetchBillingOverview(): Promise<BillingOverviewPayload> {
    const res = await api.get<{ data: BillingOverviewPayload }>('/platform/subscription');
    return res.data.data;
}

export async function fetchPlatformPlans(): Promise<{ data: SubscriptionPlanRecord[]; gateways: GatewayCatalogEntry[] }> {
    const res = await api.get<{ data: SubscriptionPlanRecord[]; gateways: GatewayCatalogEntry[] }>('/platform/plans');
    return res.data;
}

export async function subscribeToPlan(payload: {
    plan_id: number;
    billing_cycle: BillingCycleType;
    provider: GatewayCode;
    reference_number?: string;
}): Promise<Record<string, unknown>> {
    const res = await api.post<{ data: Record<string, unknown> }>('/platform/subscription/subscribe', payload);
    return res.data.data;
}

export async function changeSubscriptionPlan(payload: {
    plan_id: number;
    billing_cycle: BillingCycleType;
    provider: GatewayCode;
}): Promise<Record<string, unknown>> {
    const res = await api.post<{ data: Record<string, unknown> }>('/platform/subscription/change-plan', payload);
    return res.data.data;
}

export async function cancelSubscription(payload: { immediate?: boolean; reason?: string }): Promise<SubscriptionRecord> {
    const res = await api.post<{ data: SubscriptionRecord }>('/platform/subscription/cancel', payload);
    return res.data.data;
}

export async function fetchPlatformInvoices(page = 1): Promise<PaginatedResponse<PlatformInvoiceRecord>> {
    const res = await api.get<PaginatedResponse<PlatformInvoiceRecord>>('/platform/billing/invoices', { params: { page } });
    return res.data;
}

export async function fetchBillingCycles(page = 1): Promise<PaginatedResponse<BillingCycleRecord>> {
    const res = await api.get<PaginatedResponse<BillingCycleRecord>>('/platform/billing/cycles', { params: { page } });
    return res.data;
}

export async function fetchSubscriptionPayments(page = 1): Promise<PaginatedResponse<SubscriptionPaymentRecord>> {
    const res = await api.get<PaginatedResponse<SubscriptionPaymentRecord>>('/platform/billing/payments', { params: { page } });
    return res.data;
}

export async function downloadPlatformInvoicePdf(idOrUuid: string | number, locale?: string): Promise<Blob> {
    const res = await api.get(`/platform/billing/invoices/${idOrUuid}/pdf`, {
        params: locale ? { locale } : undefined,
        responseType: 'blob',
    });
    return res.data as Blob;
}
