import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import { i18n } from '@/i18n';
import TvDisplayView from '@/views/public/TvDisplayView.vue';
import RestaurantAnalyticsView from '@/views/restaurant/RestaurantAnalyticsView.vue';
import * as signageService from '@/services/signageService';
import * as analyticsService from '@/services/analyticsService';
import { useAuthStore } from '@/stores/auth';

describe('Phase 10 TV Display & Executive Analytics', () => {
    beforeEach(() => {
        localStorage.clear();
        setActivePinia(createPinia());
        vi.restoreAllMocks();
    });

    it('renders 4K TV signage board with Arabic RTL support and live kitchen strip', async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [{ path: '/display/:token', component: TvDisplayView }],
        });
        await router.push('/display/tv_token_4k');
        await router.isReady();

        vi.spyOn(signageService, 'fetchPublicDisplay').mockResolvedValue({
            screen: {
                uuid: 'scr-1',
                name: 'Main Wall 4K',
                code: 'TV-1',
                resolution_preset: '3840x2160',
                orientation: 'landscape',
                theme_preset: 'dark_bistro',
                locale: 'ar',
                slide_duration_seconds: 8,
                transition_style: 'fade',
                refresh_interval_seconds: 30,
                is_active: true,
                show_prices: true,
                show_qr_order_callout: true,
                show_kitchen_ready_strip: true,
            },
            restaurant: {
                name: 'Dar El Yasmine',
                translations: { ar: { name: 'دار الياسمين' } },
                currency_code: 'DZD',
                currency_minor_unit: 2,
                default_locale: 'ar',
                qr_path: '/q/demo-token',
            },
            categories: [
                {
                    id: 1,
                    name: { en: 'Grill', fr: 'Grillades', ar: 'مشويات' },
                    products: [
                        {
                            id: 10,
                            name: { en: 'Lamb Chops', fr: 'Agneau', ar: 'أضلاع مشوية' },
                            description: { en: '', fr: '', ar: 'طبق مشوي' },
                            base_price_minor: 180000,
                            is_featured: true,
                            prep_time_minutes: 15,
                            image_url: '/images/dish-lamb-platter.jpg',
                        },
                    ],
                },
            ],
            slides: [],
            kitchen_queue: [{ order_number: 'ORD-501', status: 'ready', order_type: 'takeaway' }],
            server_time: '2026-12-18T21:00:00Z',
        });

        const wrapper = mount(TvDisplayView, { global: { plugins: [router, i18n] } });
        await flushPromises();

        expect(wrapper.find('[dir="rtl"]').exists()).toBe(true);
        expect(wrapper.text()).toContain('دار الياسمين');
        expect(wrapper.text()).toContain('أضلاع مشوية');
        expect(wrapper.text()).toContain('#ORD-501');
    });

    it('renders analytics KPIs, hourly bars, top products, and payment mix', async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [{ path: '/app/analytics', component: RestaurantAnalyticsView }],
        });
        await router.push('/app/analytics');
        await router.isReady();

        const auth = useAuthStore();
        auth.setTenantSession({
            token: 't1',
            user: { id: 1, uuid: 'u1', name: 'Owner', email: 'o@t.local' } as any,
            restaurant: { id: 1, uuid: 'r1', name: 'Dar', slug: 'dar' } as any,
            role: 'restaurant_owner',
            permissions: ['reports.view'],
            memberships: [],
        });
        vi.spyOn(auth, 'fetchTenantContext').mockResolvedValue(undefined as any);

        vi.spyOn(analyticsService, 'fetchAnalyticsOverview').mockResolvedValue({
            range: '30d',
            since: '2026-11-18T00:00:00Z',
            currency_code: 'DZD',
            currency_minor_unit: 2,
            kpis: {
                gross_revenue_minor: 500000,
                net_revenue_minor: 480000,
                discounts_minor: 0,
                tax_minor: 75000,
                refunds_minor: 20000,
                orders_count: 14,
                average_ticket_minor: 35714,
                avg_kitchen_prep_minutes: 12.5,
                delayed_orders_count: 1,
                qr_scans_count: 40,
                qr_conversion_pct: 35,
            },
            channels: [],
            payment_methods: [{ method: 'cash', count: 10, amount_minor: 400000 }],
            top_products: [{ product_id: 1, name: { en: 'Lamb Chops', fr: 'Agneau', ar: 'مشوي' }, quantity_sold: 12, revenue_minor: 360000 }],
            hourly_distribution: Array.from({ length: 24 }, (_, h) => ({ hour: h, orders: h === 20 ? 5 : 0, revenue_minor: h === 20 ? 200000 : 0 })),
        });

        const wrapper = mount(RestaurantAnalyticsView, { global: { plugins: [router, i18n] } });
        await flushPromises();

        expect(wrapper.text()).toContain('14');
        expect(wrapper.text()).toContain('12.5m');
        expect(wrapper.text()).toContain('35%');
        expect(wrapper.text()).toContain('Lamb Chops');
    });
});
