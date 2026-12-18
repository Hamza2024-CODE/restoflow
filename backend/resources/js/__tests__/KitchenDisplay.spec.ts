import { describe, it, expect, vi, beforeEach, afterEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import { i18n, applyDocumentLocale } from '@/i18n';
import KitchenDisplayView from '@/views/kitchen/KitchenDisplayView.vue';
import { useAuthStore } from '@/stores/auth';
import { kitchenService, type KitchenBoardPayload } from '@/services/kitchenService';

function makeBoardPayload(): KitchenBoardPayload {
    return {
        board_version: 'v1-abc',
        server_now: new Date().toISOString(),
        transport: {
            driver: 'polling',
            poll_interval_seconds: 5,
            sound_enabled: true,
            sound_profile: 'chime_standard',
        },
        statistics: {
            active_total: 1,
            new_count: 1,
            confirmed_count: 0,
            preparing_count: 0,
            ready_count: 0,
            delayed_count: 0,
            urgent_count: 0,
        },
        stations: [
            {
                uuid: 'st-gen',
                code: 'GENERAL',
                name: { en: 'General Kitchen', fr: 'Cuisine Generale', ar: 'المطبخ العام' },
                color: '#3B82F6',
                icon: 'Utensils',
                is_default: true,
                is_active: true,
            },
            {
                uuid: 'st-grill',
                code: 'GRILL',
                name: { en: 'Grill Line', fr: 'Grillades', ar: 'قسم المشويات' },
                color: '#EF4444',
                icon: 'Flame',
                is_default: false,
                is_active: true,
            },
        ],
        columns: {
            new: [
                {
                    uuid: 'ord-kds-1',
                    order_number: 'DYN-701',
                    order_type: 'dine_in',
                    status: 'pending',
                    column: 'new',
                    priority: 'normal',
                    priority_score: 115,
                    priority_reason: 'standard',
                    table_label: 'T-03',
                    table_zone: 'Salon',
                    customer_name: 'Nabil',
                    customer_notes: 'Serve hot',
                    kitchen_notes: null,
                    estimated_prep_minutes: 15,
                    elapsed_waiting_seconds: 90,
                    prep_elapsed_seconds: 0,
                    delay_minutes: 0,
                    is_delayed: false,
                    created_at: new Date().toISOString(),
                    kitchen_received_at: new Date().toISOString(),
                    accepted_at: null,
                    preparing_at: null,
                    ready_at: null,
                    kds_updated_at: new Date().toISOString(),
                    items_progress: { total: 1, completed: 0, preparing: 0, all_completed: false },
                    items: [
                        {
                            id: 301,
                            product_name: { en: 'Mechoui Plate', fr: 'Mechoui', ar: 'مشوي' },
                            variation_name: null,
                            quantity: 1,
                            extras: [],
                            notes: null,
                            kitchen_status: 'pending',
                            requires_kitchen: true,
                            station: {
                                uuid: 'st-grill',
                                code: 'GRILL',
                                name: { en: 'Grill Line', fr: 'Grillades', ar: 'قسم المشويات' },
                                color: '#EF4444',
                                icon: 'Flame',
                            },
                            started_at: null,
                            completed_at: null,
                            prep_duration_seconds: null,
                        },
                    ],
                },
            ],
            confirmed: [],
            preparing: [],
            ready: [],
        },
    };
}

describe('KitchenDisplayView full dashboard', () => {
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

    it('renders board, station tabs, fullscreen fallback notice, and offline state safely', async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/app', component: { template: '<div />' } },
                { path: '/restaurant/kitchen', component: KitchenDisplayView },
            ],
        });
        await router.push('/restaurant/kitchen');
        await router.isReady();

        const auth = useAuthStore();
        auth.setTenantSession({
            token: 'test-token',
            user: { id: 1, uuid: 'u1', name: 'Chef Malik', email: 'chef@test.local', preferred_locale: 'en' } as any,
            restaurant: { id: 1, uuid: 'r1', name: 'Dar El Yasmine', slug: 'dar-el-yasmine', default_locale: 'en' } as any,
            role: 'kitchen_manager',
            permissions: [
                'restaurant.dashboard.view',
                'kitchen.view',
                'kitchen.manage',
                'kitchen.orders.update',
                'kitchen.items.update',
                'kitchen.stations.manage',
                'kitchen.metrics.view',
            ],
            memberships: [],
        });

        vi.spyOn(kitchenService, 'getBoard').mockResolvedValue(makeBoardPayload());
        vi.spyOn(kitchenService, 'getMetrics').mockResolvedValue({
            generated_at: new Date().toISOString(),
            orders_by_status: { new: 1, confirmed: 0, preparing: 0, ready: 0, completed_today: 4 },
            avg_item_prep_seconds: 300,
            stations: [],
        });

        const wrapper = mount(KitchenDisplayView, {
            global: { plugins: [i18n, router] },
        });
        await flushPromises();

        expect(wrapper.text()).toContain('RestoFlow Kitchen');
        expect(wrapper.text()).toContain('#DYN-701');
        expect(wrapper.text()).toContain('Mechoui Plate');
        expect(wrapper.text()).toContain('Grill Line');

        // Click station tab filters board via station_uuid
        const grillTab = wrapper.findAll('button').find((b) => b.text().includes('Grill Line'));
        await grillTab!.trigger('click');
        await flushPromises();
        expect(kitchenService.getBoard).toHaveBeenLastCalledWith({
            station_uuid: 'st-grill',
            order_type: undefined,
            priority: undefined,
        });

        // Fullscreen unsupported fallback displays banner instead of throwing
        const fsBtn = wrapper.findAll('button').find((b) => b.text().includes('Fullscreen'));
        await fsBtn!.trigger('click');
        await flushPromises();
        expect(wrapper.text()).toContain('Fullscreen unavailable in this browser');

        // Offline error triggers readable offline indicator
        vi.spyOn(kitchenService, 'getBoard').mockRejectedValueOnce(new Error('Timeout'));
        const refreshBtn = wrapper.findAll('button').find((b) => b.text().includes('Sync Now'));
        await refreshBtn!.trigger('click');
        await flushPromises();
        expect(wrapper.text()).toContain('Offline');

        wrapper.unmount();
    });
});
