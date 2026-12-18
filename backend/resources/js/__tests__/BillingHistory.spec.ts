import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import { i18n } from '@/i18n';
import BillingHistoryView from '@/views/billing/BillingHistoryView.vue';
import * as billingService from '@/services/billingService';
import { useAuthStore } from '@/stores/auth';

describe('BillingHistoryView', () => {
    beforeEach(() => {
        localStorage.clear();
        setActivePinia(createPinia());
        vi.restoreAllMocks();
    });

    it('lists platform invoices separately from customer invoices alongside billing cycles and payments', async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/restaurant/billing/history', component: BillingHistoryView },
                { path: '/restaurant/billing', component: { template: '<div />' } },
            ],
        });
        await router.push('/restaurant/billing/history');
        await router.isReady();

        const auth = useAuthStore();
        auth.setTenantSession({
            token: 't1',
            user: { id: 1, uuid: 'u1', name: 'Owner', email: 'o@t.local' } as any,
            restaurant: { id: 1, uuid: 'r1', name: 'Dar', slug: 'dar' } as any,
            role: 'restaurant_owner',
            permissions: ['billing.invoices.view', 'billing.payments.view'],
            memberships: [],
        });
        vi.spyOn(auth, 'fetchTenantContext').mockResolvedValue(undefined as any);

        vi.spyOn(billingService, 'fetchPlatformInvoices').mockResolvedValue({
            data: [
                {
                    id: 1,
                    uuid: 'pi-1',
                    invoice_number: 'PLAT-2026-000001',
                    status: 'paid',
                    currency_code: 'DZD',
                    currency_minor_unit: 2,
                    subtotal_minor: 790000,
                    tax_minor: 150100,
                    total_minor: 940100,
                    paid_minor: 940100,
                    remaining_minor: 0,
                    issued_at: '2026-12-18T10:00:00Z',
                    due_at: null,
                    paid_at: '2026-12-18T10:05:00Z',
                    plan_snapshot: {},
                },
            ],
            current_page: 1,
            last_page: 1,
            total: 1,
            per_page: 20,
        });
        vi.spyOn(billingService, 'fetchBillingCycles').mockResolvedValue({
            data: [
                {
                    id: 1,
                    uuid: 'bc-1',
                    billing_cycle: 'monthly',
                    period_start: '2026-12-18',
                    period_end: '2027-01-18',
                    status: 'paid',
                    total_minor: 940100,
                    currency_code: 'DZD',
                },
            ],
            current_page: 1,
            last_page: 1,
            total: 1,
            per_page: 20,
        });
        vi.spyOn(billingService, 'fetchSubscriptionPayments').mockResolvedValue({
            data: [
                {
                    id: 1,
                    uuid: 'sp-1',
                    amount_minor: 940100,
                    currency_code: 'DZD',
                    payment_method: 'online_gateway',
                    gateway_provider: 'sandbox_test',
                    gateway_transaction_id: 'sbx_123',
                    reference_number: null,
                    status: 'verified',
                    submitted_at: '2026-12-18T10:00:00Z',
                },
            ],
            current_page: 1,
            last_page: 1,
            total: 1,
            per_page: 20,
        });

        const wrapper = mount(BillingHistoryView, { global: { plugins: [router, i18n] } });
        await flushPromises();

        expect(wrapper.text()).toContain('PLAT-2026-000001');
        expect(wrapper.text()).toContain('2026-12-18 - 2027-01-18');
        expect(wrapper.text()).toContain('sandbox_test');
    });
});
