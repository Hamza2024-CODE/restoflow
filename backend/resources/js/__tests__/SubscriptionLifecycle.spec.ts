import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import { i18n } from '@/i18n';
import SubscriptionOverviewView from '@/views/billing/SubscriptionOverviewView.vue';
import * as billingService from '@/services/billingService';
import { useAuthStore } from '@/stores/auth';

describe('SubscriptionOverviewView', () => {
    beforeEach(() => {
        localStorage.clear();
        setActivePinia(createPinia());
        vi.restoreAllMocks();
    });

    it('shows grace period badge, quota usage, and disables auto-renew on cancel click', async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/restaurant/billing', component: SubscriptionOverviewView },
                { path: '/restaurant/billing/plans', component: { template: '<div />' } },
                { path: '/restaurant/billing/history', component: { template: '<div />' } },
            ],
        });
        await router.push('/restaurant/billing');
        await router.isReady();

        const auth = useAuthStore();
        auth.setTenantSession({
            token: 't1',
            user: { id: 1, uuid: 'u1', name: 'Owner', email: 'o@t.local' } as any,
            restaurant: { id: 1, uuid: 'r1', name: 'Dar', slug: 'dar' } as any,
            role: 'restaurant_owner',
            permissions: ['billing.view', 'billing.cancel'],
            memberships: [],
        });
        vi.spyOn(auth, 'fetchTenantContext').mockResolvedValue(undefined as any);

        vi.spyOn(billingService, 'fetchBillingOverview').mockResolvedValue({
            subscription: {
                id: 5,
                uuid: 'sub-5',
                plan_id: 3,
                pending_plan_id: null,
                status: 'grace_period',
                billing_cycle: 'monthly',
                pending_billing_cycle: null,
                scheduled_change_at: null,
                price_minor: 790000,
                currency_code: 'DZD',
                starts_at: '2026-11-18T00:00:00Z',
                ends_at: '2026-12-18T00:00:00Z',
                grace_ends_at: '2026-12-25T00:00:00Z',
                trial_ends_at: null,
                next_billing_at: '2026-12-18T00:00:00Z',
                auto_renew: true,
                plan: {
                    id: 3,
                    code: 'professional',
                    name: { en: 'Professional', fr: 'Professionnel', ar: 'الاحترافية' },
                    description: { en: '', fr: '', ar: '' },
                    price_monthly_minor: 790000,
                    price_yearly_minor: 7900000,
                    currency_code: 'DZD',
                    trial_days: 14,
                    max_menus: 5,
                    max_products: 500,
                    max_staff: 25,
                    max_tables: 60,
                    features: {},
                    is_featured: true,
                    sort_order: 3,
                },
            },
            limits: { max_menus: 5, max_products: 500, max_staff: 25, max_tables: 60 },
            usage: { menus: 2, products: 30, staff: 5, tables: 12 },
            gateways: [],
        });

        const cancelSpy = vi.spyOn(billingService, 'cancelSubscription').mockResolvedValue({} as any);

        const wrapper = mount(SubscriptionOverviewView, { global: { plugins: [router, i18n] } });
        await flushPromises();

        expect(wrapper.text()).toContain('Grace Period');
        expect(wrapper.text()).toContain('2 / 5');
        expect(wrapper.text()).toContain('Professional');

        const cancelBtn = wrapper.findAll('button').find((b) => b.text().includes('Cancel Auto-Renewal'));
        expect(cancelBtn).toBeDefined();
        await cancelBtn!.trigger('click');
        await flushPromises();
        expect(cancelSpy).toHaveBeenCalledTimes(1);
    });
});
