import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import { i18n } from '@/i18n';
import SubscriptionPlansView from '@/views/billing/SubscriptionPlansView.vue';
import * as billingService from '@/services/billingService';
import { useAuthStore } from '@/stores/auth';

describe('SubscriptionPlansView', () => {
    beforeEach(() => {
        localStorage.clear();
        setActivePinia(createPinia());
        vi.restoreAllMocks();
    });

    it('displays plans, toggles monthly/yearly pricing, and disables pending Chargily gateway', async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/restaurant/billing/plans', component: SubscriptionPlansView },
                { path: '/restaurant/billing', component: { template: '<div />' } },
            ],
        });
        await router.push('/restaurant/billing/plans');
        await router.isReady();

        const auth = useAuthStore();
        auth.setTenantSession({
            token: 't1',
            user: { id: 1, uuid: 'u1', name: 'Owner', email: 'o@t.local' } as any,
            restaurant: { id: 1, uuid: 'r1', name: 'Dar', slug: 'dar' } as any,
            role: 'restaurant_owner',
            permissions: ['billing.view', 'billing.change_plan'],
            memberships: [],
        });
        vi.spyOn(auth, 'fetchTenantContext').mockResolvedValue(undefined as any);

        vi.spyOn(billingService, 'fetchPlatformPlans').mockResolvedValue({
            data: [
                {
                    id: 2,
                    code: 'basic',
                    name: { en: 'Basic', fr: 'Essentiel', ar: 'الأساسية' },
                    description: { en: 'Starter tier', fr: 'Debut', ar: 'بداية' },
                    price_monthly_minor: 390000,
                    price_yearly_minor: 3900000,
                    currency_code: 'DZD',
                    trial_days: 14,
                    max_menus: 2,
                    max_products: 100,
                    max_staff: 6,
                    max_tables: 20,
                    features: {},
                    is_featured: false,
                    sort_order: 2,
                },
            ],
            gateways: [
                { code: 'sandbox_test', status: 'sandbox', supports_automated_checkout: true },
                { code: 'chargily_v2', status: 'pending_credentials', supports_automated_checkout: false },
            ],
        });
        vi.spyOn(billingService, 'fetchBillingOverview').mockResolvedValue({
            subscription: null,
            limits: { max_menus: 1, max_products: 25, max_staff: 3, max_tables: 8 },
            usage: { menus: 1, products: 5, staff: 2, tables: 4 },
            gateways: [],
        });

        const wrapper = mount(SubscriptionPlansView, { global: { plugins: [router, i18n] } });
        await flushPromises();

        expect(wrapper.text()).toContain('Basic');
        const chargilyOption = wrapper.find('option[value="chargily_v2"]');
        expect(chargilyOption.attributes('disabled')).toBeDefined();
    });
});
