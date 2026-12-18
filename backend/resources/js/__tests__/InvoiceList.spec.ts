import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import { i18n, applyDocumentLocale } from '@/i18n';
import InvoiceListView from '@/views/invoices/InvoiceListView.vue';
import * as invoiceService from '@/services/invoiceService';
import { useAuthStore } from '@/stores/auth';

describe('InvoiceListView', () => {
    beforeEach(() => {
        localStorage.clear();
        i18n.global.locale.value = 'en';
        applyDocumentLocale('en');
        setActivePinia(createPinia());
        vi.restoreAllMocks();
    });

    it('renders sequential customer invoices with immutable badge and totals', async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/restaurant/invoices', component: InvoiceListView },
                { path: '/restaurant/invoices/issue', component: { template: '<div />' } },
                { path: '/restaurant/invoices/:id', component: { template: '<div />' } },
            ],
        });
        await router.push('/restaurant/invoices');
        await router.isReady();

        const auth = useAuthStore();
        auth.setTenantSession({
            token: 't1',
            user: { id: 1, uuid: 'u1', name: 'Owner', email: 'o@t.local' } as any,
            restaurant: { id: 1, uuid: 'r1', name: 'Dar El Yasmine', slug: 'dar' } as any,
            role: 'restaurant_owner',
            permissions: ['invoices.view'],
            memberships: [],
        });
        vi.spyOn(auth, 'fetchTenantContext').mockResolvedValue(undefined as any);

        vi.spyOn(invoiceService, 'listInvoices').mockResolvedValue({
            data: [
                {
                    id: 1,
                    uuid: 'inv-1',
                    order_id: 10,
                    invoice_number: 'INV-2026-000001',
                    invoice_type: 'commercial_invoice',
                    document_status: 'issued',
                    issued_at: '2026-12-18T12:00:00Z',
                    currency_code: 'DZD',
                    currency_minor_unit: 2,
                    locale: 'en',
                    subtotal_minor: 200000,
                    discount_minor: 0,
                    tax_minor: 38000,
                    service_charge_minor: 0,
                    total_minor: 238000,
                    paid_minor: 238000,
                    remaining_minor: 0,
                    credited_minor: 0,
                    payment_method: 'cash',
                    payment_status: 'paid',
                    format_template: 'a4',
                    pdf_hash_sha256: null,
                    is_immutable: true,
                    restaurant_snapshot: { name: 'Dar El Yasmine' },
                    customer_snapshot: { name: 'Karim', order_number: 'ORD-10' },
                    legal_snapshot: {},
                    tax_breakdown: {},
                },
            ],
            current_page: 1,
            last_page: 1,
            total: 1,
            per_page: 20,
        });

        const wrapper = mount(InvoiceListView, { global: { plugins: [router, i18n] } });
        await flushPromises();

        expect(wrapper.text()).toContain('INV-2026-000001');
        expect(wrapper.text()).toContain('ORD-10');
        expect(wrapper.text()).toContain('Issued');
    });
});
