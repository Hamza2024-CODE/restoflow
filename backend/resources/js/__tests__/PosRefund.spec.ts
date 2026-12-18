import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import { i18n } from '@/i18n';
import PosRefundView from '@/views/pos/PosRefundView.vue';
import { useAuthStore } from '@/stores/auth';
import { posService } from '@/services/posService';

describe('PosRefundView', () => {
    beforeEach(() => {
        i18n.global.locale.value = 'en';
        setActivePinia(createPinia());
        vi.restoreAllMocks();
    });

    it('shows approve action only to authorized supervisors/managers and approves pending refunds', async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/app', component: { template: '<div />' } },
                { path: '/restaurant/pos', component: { template: '<div />' } },
                { path: '/restaurant/pos/orders', component: { template: '<div />' } },
                { path: '/restaurant/pos/refunds', component: PosRefundView },
            ],
        });
        await router.push('/restaurant/pos/refunds');
        await router.isReady();

        const auth = useAuthStore();
        auth.setTenantSession({
            token: 'sup-token',
            user: { id: 2, uuid: 'u2', name: 'Supervisor', email: 'sup@t.local', preferred_locale: 'en' } as any,
            restaurant: { id: 1, uuid: 'r1', name: 'Dar', slug: 'dar', default_locale: 'en' } as any,
            role: 'supervisor',
            permissions: ['restaurant.dashboard.view', 'pos.refunds.create', 'pos.refunds.approve'],
            memberships: [],
        });

        vi.spyOn(posService, 'listRefunds').mockResolvedValue([
            {
                uuid: 'ref-uuid-1',
                refund_number: 'RFD-261218-0001',
                status: 'pending_approval',
                reason: 'Cold dish',
                amount_minor: 50000,
                currency_code: 'DZD',
                order: { order_number: 'POS-261218-0001' },
            },
        ]);
        vi.spyOn(posService, 'approveRefund').mockResolvedValue({ uuid: 'ref-uuid-1', status: 'completed' });

        const wrapper = mount(PosRefundView, {
            global: { plugins: [i18n, router] },
        });
        await flushPromises();

        expect(wrapper.text()).toContain('RFD-261218-0001');
        expect(wrapper.text()).toContain('Pending Approval');

        const approveBtn = wrapper.findAll('button').find((b) => b.text().includes('Approve & Settle Refund'));
        expect(approveBtn).toBeDefined();
        await approveBtn!.trigger('click');
        await flushPromises();

        expect(posService.approveRefund).toHaveBeenCalledWith('ref-uuid-1');
    });
});
