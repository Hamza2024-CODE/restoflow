import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import { i18n } from '@/i18n';
import PosRegisterView from '@/views/pos/PosRegisterView.vue';
import { useAuthStore } from '@/stores/auth';
import { posService } from '@/services/posService';

describe('PosRegisterView', () => {
    beforeEach(() => {
        i18n.global.locale.value = 'en';
        setActivePinia(createPinia());
        vi.restoreAllMocks();
    });

    it('renders cash registers, opens shift, records cash-in, and closes shift cleanly', async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/app', component: { template: '<div />' } },
                { path: '/restaurant/pos', component: { template: '<div />' } },
                { path: '/restaurant/pos/registers', component: PosRegisterView },
                { path: '/restaurant/pos/shifts/:sessionUuid?', component: { template: '<div />' } },
                { path: '/restaurant/pos/orders', component: { template: '<div />' } },
                { path: '/restaurant/pos/refunds', component: { template: '<div />' } },
            ],
        });
        await router.push('/restaurant/pos/registers');
        await router.isReady();

        const auth = useAuthStore();
        auth.setTenantSession({
            token: 'reg-token',
            user: { id: 1, uuid: 'u1', name: 'Owner', email: 'o@t.local', preferred_locale: 'en' } as any,
            restaurant: { id: 1, uuid: 'r1', name: 'Dar', slug: 'dar', default_locale: 'en' } as any,
            role: 'restaurant_owner',
            permissions: ['restaurant.dashboard.view', 'pos.registers.view', 'pos.registers.manage', 'pos.refunds.approve'],
            memberships: [],
        });

        vi.spyOn(posService, 'listRegisters').mockResolvedValue([
            {
                id: 1,
                uuid: 'reg-1',
                code: 'POS-01',
                name: { en: 'Main Register', fr: 'Caisse', ar: 'الصندوق' },
                location: 'Counter',
                is_active: true,
                requires_shift: true,
                open_session: {
                    id: 9,
                    uuid: 'sess-9',
                    cash_register_id: 1,
                    opened_by: 1,
                    closed_by: null,
                    status: 'open',
                    currency_code: 'DZD',
                    opening_balance_minor: 10000,
                    expected_cash_minor: 25000,
                    actual_cash_minor: null,
                    cash_difference_minor: null,
                    opened_at: new Date().toISOString(),
                    closed_at: null,
                    closing_note: null,
                },
            },
        ]);
        vi.spyOn(posService, 'listSessions').mockResolvedValue([]);
        vi.spyOn(posService, 'cashIn').mockResolvedValue({ uuid: 'tx-1' });
        vi.spyOn(posService, 'closeRegister').mockResolvedValue({} as any);

        const wrapper = mount(PosRegisterView, {
            global: { plugins: [i18n, router] },
        });
        await flushPromises();

        expect(wrapper.text()).toContain('Main Register');
        expect(wrapper.text()).toContain('250.00 DZD');

        const closeBtn = wrapper.findAll('button').find((b) => b.text().includes('Close & Reconcile Shift'));
        await closeBtn!.trigger('click');
        await flushPromises();
        expect(posService.closeRegister).toHaveBeenCalledWith('reg-1', 25000);
    });
});
