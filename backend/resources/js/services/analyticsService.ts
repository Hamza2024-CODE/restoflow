import { api } from '@/services/api';
import type { LocalizedText } from '@/types';

export interface AnalyticsSummary {
    range: string;
    since: string;
    currency_code: string;
    currency_minor_unit: number;
    kpis: {
        gross_revenue_minor: number;
        net_revenue_minor: number;
        discounts_minor: number;
        tax_minor: number;
        refunds_minor: number;
        orders_count: number;
        average_ticket_minor: number;
        avg_kitchen_prep_minutes: number;
        delayed_orders_count: number;
        qr_scans_count: number;
        qr_conversion_pct: number;
    };
    channels: Array<{ channel: string; orders: number; revenue_minor: number }>;
    payment_methods: Array<{ method: string; count: number; amount_minor: number }>;
    top_products: Array<{
        product_id: number | null;
        name: LocalizedText;
        quantity_sold: number;
        revenue_minor: number;
    }>;
    hourly_distribution: Array<{ hour: number; orders: number; revenue_minor: number }>;
}

export async function fetchAnalyticsOverview(range = '30d'): Promise<AnalyticsSummary> {
    const res = await api.get<{ data: AnalyticsSummary }>('/restaurant/analytics/overview', {
        params: { range },
    });
    return res.data.data;
}
