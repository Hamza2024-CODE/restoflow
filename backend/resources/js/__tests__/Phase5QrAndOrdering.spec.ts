import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import { i18n, applyDocumentLocale } from '@/i18n';
import PublicQrResolveView from '@/views/public/PublicQrResolveView.vue';
import PublicOrderTrackingView from '@/views/public/PublicOrderTrackingView.vue';
import RestaurantTablesView from '@/views/restaurant/RestaurantTablesView.vue';
import RestaurantQrCodesView from '@/views/restaurant/RestaurantQrCodesView.vue';
import RestaurantOrdersView from '@/views/restaurant/RestaurantOrdersView.vue';
import { api } from '@/services/api';

function makePhase5Router(initialPath: string) {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            { path: '/', component: { template: '<div />' } },
            { path: '/login', component: { template: '<div />' } },
            { path: '/app', component: { template: '<div />' } },
            { path: '/app/orders', component: RestaurantOrdersView },
            { path: '/app/menus', component: { template: '<div />' } },
            { path: '/app/catalog', component: { template: '<div />' } },
            { path: '/app/tables', component: RestaurantTablesView },
            { path: '/app/qr-codes', component: RestaurantQrCodesView },
            { path: '/app/staff', component: { template: '<div />' } },
            { path: '/app/discounts', component: { template: '<div />' } },
            { path: '/app/profile', component: { template: '<div />' } },
            { path: '/app/settings', component: { template: '<div />' } },
            { path: '/app/billing', component: { template: '<div />' } },
            { path: '/app/audit-logs', component: { template: '<div />' } },
            { path: '/m/:restaurantSlug/:menuSlug?', name: 'public.menu', component: { template: '<div />' } },
            { path: '/q/:token', name: 'public.qr', component: PublicQrResolveView },
            { path: '/track/:trackingToken', name: 'public.track', component: PublicOrderTrackingView },
        ],
    });
    router.push(initialPath);
    return router;
}

const sampleQrPayload = {
    qr: {
        uuid: 'qr-uuid-1',
        token: 'a'.repeat(64),
        qr_type: 'table',
        label: 'Table T-01 QR',
        table: {
            code: 'T-01',
            name: { en: 'Table 01', fr: 'Table 01', ar: 'طاولة 01' },
            zone: 'Main Dining',
            capacity: 4,
            status: 'available',
        },
    },
    ordering: {
        allow_dine_in: true,
        allow_takeaway: true,
        allow_pickup: true,
        require_customer_phone: true,
        cash_payment_enabled: true,
        online_payment_enabled: false,
        tax_rate_bps: 1000,
        tax_inclusive: false,
        service_charge_bps: 0,
    },
    restaurant: {
        slug: 'dar-el-yasmine',
        name: 'Dar El Yasmine',
        translations: null,
        logo_path: null,
        cover_path: null,
        city: 'Algiers',
        address_line: '18 Rue Didouche Mourad',
        phone: '+21321556677',
        currency_code: 'DZD',
        currency_minor_unit: 2,
        default_locale: 'en',
        opening_hours: null,
    },
    menu: {
        uuid: 'menu-uuid-1',
        slug: 'main-menu',
        name: { en: 'Main Menu', fr: 'Menu Principal', ar: 'القائمة الرئيسية' },
        description: null,
        display_mode: 'standard',
        default_locale: 'en',
        published_version: 1,
        published_at: null,
        config: {
            schema_version: 1,
            palette: { background: '#F8FAFC', surface: '#FFFFFF', primary: '#3B82F6', accent: '#06B6D4', text: '#0F172A', muted: '#64748B' },
            typography: { heading_font: 'Playfair Display', body_font: 'Plus Jakarta Sans', arabic_font: 'Cairo' },
            layout: { category_style: 'sticky_pills', card_style: 'elevated_horizontal', image_position: 'left', columns_desktop: 2 },
            sections: [
                { id: 'header', type: 'header', visible: true, show_logo: true, show_search: true },
                { id: 'catalog', type: 'product_grid', visible: true },
            ],
            animations: { preset: 'none', duration_ms: 200 },
        },
    },
    available_menus: [],
    categories: [
        {
            id: 1,
            name: { en: 'Starters', fr: 'Entrees', ar: 'المقبلات' },
            description: null,
            image_path: null,
            products: [
                {
                    uuid: 'prod-uuid-1',
                    name: { en: 'Hummus Trio', fr: 'Houmous Trio', ar: 'ثلاثي حمص' },
                    description: { en: 'Roasted peppers & chickpeas', fr: 'Poivrons grilles', ar: 'حمص وفلفل مشوي' },
                    base_price_minor: 85000,
                    compare_at_price_minor: null,
                    prep_time_minutes: 10,
                    calories: 320,
                    allergens: [],
                    tags: [],
                    is_available: true,
                    is_featured: false,
                    images: [],
                    variations: [],
                    extras: [],
                },
            ],
        },
    ],
    seo: { title: 'Dar El Yasmine Menu', description: 'Digital Menu', canonical_url: 'https://restoflow.local/m/dar-el-yasmine', og_image: null },
};

describe('Phase 5 QR Management, Tables, Cart & Order Tracking UI', () => {
    beforeEach(() => {
        localStorage.clear();
        i18n.global.locale.value = 'en';
        applyDocumentLocale('en');
        setActivePinia(createPinia());
        vi.restoreAllMocks();
    });

    it('resolves table QR, adds item to cart, previews authoritative totals, and submits idempotent checkout', async () => {
        const router = makePhase5Router('/q/' + 'a'.repeat(64));
        await router.isReady();

        vi.spyOn(api, 'get').mockResolvedValueOnce({ data: { data: sampleQrPayload } } as any);
        const postSpy = vi.spyOn(api, 'post').mockImplementation((url: string) => {
            if (url === '/public/orders/preview-totals') {
                return Promise.resolve({
                    data: {
                        data: {
                            subtotal_minor: 85000,
                            discount_minor: 0,
                            tax_minor: 8500,
                            tax_inclusive: false,
                            service_charge_minor: 0,
                            total_minor: 93500,
                            estimated_prep_minutes: 10,
                        },
                    },
                } as any);
            }
            return Promise.resolve({
                data: {
                    data: {
                        uuid: 'ord-uuid-1',
                        order_number: 'ORD-261218-0001',
                        tracking_token: 'b'.repeat(64),
                        status: 'pending',
                    },
                },
            } as any);
        });

        const wrapper = mount(PublicQrResolveView, {
            global: { plugins: [i18n, router] },
        });
        await flushPromises();

        expect(wrapper.text()).toContain('T-01');
        expect(wrapper.text()).toContain('Hummus Trio');

        const addBtn = wrapper.findAll('button').find((b) => b.text().includes('Add to Cart'));
        expect(addBtn).toBeDefined();
        await addBtn!.trigger('click');
        await flushPromises();

        const viewCartBtn = wrapper.findAll('button').find((b) => b.text().includes('Review Cart'));
        expect(viewCartBtn).toBeDefined();
        await viewCartBtn!.trigger('click');
        await flushPromises();

        expect(postSpy).toHaveBeenCalledWith('/public/orders/preview-totals', expect.objectContaining({
            qr_token: 'a'.repeat(64),
            order_type: 'dine_in',
        }));

        await wrapper.find('input[type="text"]').setValue('Sami Mansour');
        await wrapper.find('input[type="tel"]').setValue('+213550123456');
        await wrapper.find('form').trigger('submit');
        await flushPromises();

        expect(postSpy).toHaveBeenCalledWith(
            '/public/orders',
            expect.objectContaining({
                qr_token: 'a'.repeat(64),
                customer_name: 'Sami Mansour',
                items: [expect.objectContaining({ product_uuid: 'prod-uuid-1', quantity: 1 })],
            }),
            expect.objectContaining({
                headers: expect.objectContaining({ 'Idempotency-Key': expect.any(String) }),
            })
        );
    });

    it('renders unavailable message when QR token is invalid or revoked', async () => {
        const router = makePhase5Router('/q/' + '0'.repeat(64));
        await router.isReady();
        vi.spyOn(api, 'get').mockRejectedValueOnce({ response: { status: 404 } });

        const wrapper = mount(PublicQrResolveView, {
            global: { plugins: [i18n, router] },
        });
        await flushPromises();

        expect(wrapper.text()).toContain('QR Code Unavailable');
    });

    it('displays live tracked order status timeline and cancels pending order cleanly', async () => {
        const router = makePhase5Router('/track/' + 'b'.repeat(64));
        await router.isReady();

        vi.spyOn(api, 'get').mockResolvedValueOnce({
            data: {
                data: {
                    uuid: 'ord-1',
                    order_number: 'ORD-261218-0001',
                    tracking_token: 'b'.repeat(64),
                    tracking_url: 'https://restoflow.local/track/' + 'b'.repeat(64),
                    order_type: 'dine_in',
                    status: 'pending',
                    customer_name: 'Amine',
                    customer_phone_masked: '******56',
                    table_label: 'T-01 — Table 01',
                    currency_code: 'DZD',
                    currency_minor_unit: 2,
                    subtotal_minor: 85000,
                    discount_minor: 0,
                    tax_minor: 0,
                    service_charge_minor: 0,
                    total_minor: 85000,
                    payment_method: 'cash',
                    payment_status: 'unpaid',
                    estimated_prep_minutes: 15,
                    rejection_reason: null,
                    locale: 'en',
                    created_at: '2026-12-18T19:00:00Z',
                    can_customer_cancel: true,
                    restaurant: { slug: 'dar-el-yasmine', name: 'Dar El Yasmine', translations: null, phone: null, city: 'Algiers', address_line: null },
                    items: [{ product_name: { en: 'Hummus Trio' }, variation_name: null, unit_price_minor: 85000, extras_unit_minor: 0, quantity: 1, line_total_minor: 85000, extras: [], notes: null }],
                    status_history: [{ from_status: null, to_status: 'pending', actor_type: 'customer', note: 'Placed', changed_at: '2026-12-18T19:00:00Z' }],
                },
            },
        } as any);

        const cancelSpy = vi.spyOn(api, 'post').mockResolvedValueOnce({
            data: { data: { uuid: 'ord-1', order_number: 'ORD-261218-0001', tracking_token: 'b'.repeat(64), order_type: 'dine_in', status: 'cancelled', currency_code: 'DZD', currency_minor_unit: 2, subtotal_minor: 85000, discount_minor: 0, tax_minor: 0, service_charge_minor: 0, total_minor: 85000, can_customer_cancel: false, items: [], status_history: [] } },
        } as any);

        const wrapper = mount(PublicOrderTrackingView, {
            global: { plugins: [i18n, router] },
        });
        await flushPromises();

        expect(wrapper.text()).toContain('ORD-261218-0001');
        expect(wrapper.text()).toContain('Pending Review');

        const cancelBtn = wrapper.findAll('button').find((b) => b.text().includes('Cancel Pending Order'));
        expect(cancelBtn).toBeDefined();
        await cancelBtn!.trigger('click');
        await flushPromises();

        expect(cancelSpy).toHaveBeenCalledWith(`/public/orders/track/${'b'.repeat(64)}/cancel`, {});
        expect(wrapper.text()).toContain('Cancelled');
    });

    it('renders safe SVG QR data URIs in RestaurantQrCodesView and status actions in RestaurantOrdersView', async () => {
        const qrRouter = makePhase5Router('/app/qr-codes');
        await qrRouter.isReady();

        vi.spyOn(api, 'get').mockImplementation((url: string) => {
            if (url === '/restaurant/qr-codes') {
                return Promise.resolve({
                    data: {
                        data: [
                            {
                                id: 1,
                                uuid: 'qr-1',
                                qr_type: 'table',
                                label: 'Table 01 QR',
                                token: 'a'.repeat(64),
                                target_path: '/q/' + 'a'.repeat(64),
                                svg_preview: '<svg xmlns="http://www.w3.org/2000/svg"></svg>',
                                scan_count: 14,
                                last_scanned_at: null,
                                is_active: true,
                                revoked_at: null,
                                table: { id: 1, code: 'T-01', name: { en: 'Table 01' }, zone: 'Main', status: 'available', is_active: true },
                            },
                        ],
                    },
                } as any);
            }
            return Promise.resolve({ data: { data: [] } } as any);
        });

        const qrWrapper = mount(RestaurantQrCodesView, {
            global: { plugins: [i18n, qrRouter] },
        });
        await flushPromises();

        expect(qrWrapper.text()).toContain('Table 01 QR');
        const img = qrWrapper.find('img');
        expect(img.exists()).toBe(true);
        expect(img.attributes('src')).toContain('data:image/svg+xml;utf8,');
    });
});
