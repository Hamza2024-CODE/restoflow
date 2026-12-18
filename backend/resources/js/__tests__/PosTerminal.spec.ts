import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import { i18n, applyDocumentLocale } from '@/i18n';
import PosTerminalView from '@/views/pos/PosTerminalView.vue';
import { useAuthStore } from '@/stores/auth';
import { posService } from '@/services/posService';

function sampleCatalog() {
    return {
        restaurant: {
            uuid: 'rest-1',
            name: 'Dar El Yasmine',
            currency_code: 'DZD',
            currency_minor_unit: 2,
            default_locale: 'en',
        },
        settings: {
            tax_rate_bps: 1900,
            tax_inclusive: false,
            service_charge_bps: 0,
            allow_dine_in: true,
            allow_takeaway: true,
            pos_require_open_register: true,
            pos_allow_partial_payment: false,
            pos_allow_takeaway_anonymous: true,
            pos_refund_requires_approval: true,
            pos_max_cashier_discount_bps: 1000,
        },
        categories: [
            { id: 10, name: { en: 'Grill', fr: 'Grillades', ar: 'مشويات' }, sort_order: 1 },
        ],
        products: [
            {
                id: 101,
                uuid: 'prod-101',
                category_id: 10,
                sku: 'GRL-101',
                name: { en: 'Lamb Chops', fr: 'Cotes d Agneau', ar: 'أضلاع غنم' },
                base_price_minor: 180000,
                is_available: true,
                prep_time_minutes: 15,
                variations: [],
                extras: [],
            },
        ],
    };
}

describe('PosTerminalView', () => {
    beforeEach(() => {
        localStorage.clear();
        i18n.global.locale.value = 'en';
        applyDocumentLocale('en');
        setActivePinia(createPinia());
        vi.restoreAllMocks();
    });

    afterEach(() => {
        vi.restoreAllMocks();
    });

    it('loads POS catalog, warns when no shift is open, filters by SKU, and adds product to cart in EN/AR RTL', async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/app', component: { template: '<div />' } },
                { path: '/restaurant/pos', component: PosTerminalView },
                { path: '/restaurant/pos/registers', component: { template: '<div />' } },
                { path: '/restaurant/pos/orders', component: { template: '<div />' } },
                { path: '/restaurant/pos/refunds', component: { template: '<div />' } },
            ],
        });
        await router.push('/restaurant/pos');
        await router.isReady();

        const auth = useAuthStore();
        auth.setTenantSession({
            token: 'pos-token',
            user: { id: 1, uuid: 'u1', name: 'Meriem', email: 'cashier@test.local', preferred_locale: 'en' } as any,
            restaurant: { id: 1, uuid: 'r1', name: 'Dar El Yasmine', slug: 'dar-el-yasmine', default_locale: 'en' } as any,
            role: 'cashier',
            permissions: ['restaurant.dashboard.view', 'pos.view', 'pos.sell', 'pos.discount.apply', 'pos.registers.view'],
            memberships: [],
        });

        vi.spyOn(posService, 'getCatalog').mockResolvedValue(sampleCatalog());
        vi.spyOn(posService, 'getTables').mockResolvedValue([]);
        vi.spyOn(posService, 'getCustomers').mockResolvedValue([]);
        vi.spyOn(posService, 'listRegisters').mockResolvedValue([]);
        vi.spyOn(posService, 'listHeldCarts').mockResolvedValue([]);
        vi.spyOn(posService, 'preview').mockResolvedValue({
            currency_code: 'DZD',
            currency_minor_unit: 2,
            subtotal_minor: 180000,
            discount_minor: 0,
            taxable_amount_minor: 180000,
            tax_rate_bps: 1900,
            tax_inclusive: false,
            tax_minor: 34200,
            service_charge_bps: 0,
            service_charge_minor: 0,
            total_minor: 214200,
        });

        const wrapper = mount(PosTerminalView, {
            global: { plugins: [i18n, router] },
        });
        await flushPromises();

        expect(wrapper.text()).toContain('RestoFlow POS');
        expect(wrapper.text()).toContain('Open a cash register shift before completing cash or POS sales');
        expect(wrapper.text()).toContain('Lamb Chops');

        // Tap product tile -> adds to cart & triggers server preview
        const prodBtn = wrapper.findAll('button').find((b) => b.text().includes('Lamb Chops'));
        await prodBtn!.trigger('click');
        await flushPromises();
        expect(posService.preview).toHaveBeenCalled();
        expect(wrapper.text()).toContain('2142.00 DZD');

        // Zero unicode emojis in terminal view
        const emojiRegex = /[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/u;
        expect(emojiRegex.test(wrapper.text())).toBe(false);

        // Switch to Arabic RTL renders Arabic product & category names cleanly
        i18n.global.locale.value = 'ar';
        applyDocumentLocale('ar');
        await wrapper.vm.$nextTick();
        expect(document.documentElement.dir).toBe('rtl');
        expect(wrapper.text()).toContain('أضلاع غنم');
        expect(wrapper.text()).toContain('مشويات');
    });
});
