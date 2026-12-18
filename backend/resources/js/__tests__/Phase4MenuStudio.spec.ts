import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import { i18n, applyDocumentLocale } from '@/i18n';
import MenuRenderer from '@/components/menu/MenuRenderer.vue';
import MenuStudioView from '@/views/restaurant/MenuStudioView.vue';
import PublicMenuView from '@/views/public/PublicMenuView.vue';
import RestaurantMenusView from '@/views/restaurant/RestaurantMenusView.vue';
import { api } from '@/services/api';
import type { MenuStudioConfig, PublicMenuCategory } from '@/types';

function makeStudioRouter(initialPath = '/app/menus/10/studio') {
    const router = createRouter({
        history: createMemoryHistory(),
        routes: [
            { path: '/', component: { template: '<div />' } },
            { path: '/login', component: { template: '<div />' } },
            { path: '/app', component: { template: '<div />' } },
            { path: '/app/menus', component: RestaurantMenusView },
            { path: '/app/menus/:id/studio', component: MenuStudioView },
            { path: '/app/catalog', component: { template: '<div />' } },
            { path: '/app/staff', component: { template: '<div />' } },
            { path: '/app/discounts', component: { template: '<div />' } },
            { path: '/app/profile', component: { template: '<div />' } },
            { path: '/app/settings', component: { template: '<div />' } },
            { path: '/app/billing', component: { template: '<div />' } },
            { path: '/app/audit-logs', component: { template: '<div />' } },
            { path: '/m/:restaurantSlug/:menuSlug?', name: 'public.menu', component: PublicMenuView },
        ],
    });
    router.push(initialPath);
    return router;
}

const sampleConfig: MenuStudioConfig = {
    schema_version: 1,
    tier: 'standard',
    palette: {
        background: '#F8FAFC',
        surface: '#FFFFFF',
        primary: '#3B82F6',
        accent: '#06B6D4',
        text: '#0F172A',
        muted: '#64748B',
    },
    typography: {
        heading_font: 'Playfair Display',
        body_font: 'Plus Jakarta Sans',
        arabic_font: 'Cairo',
    },
    layout: {
        category_style: 'sticky_pills',
        card_style: 'elevated_horizontal',
        image_position: 'left',
        button_style: 'rounded',
        columns_desktop: 2,
        columns_tv: 3,
        show_logo: true,
        show_search: true,
        show_prices: true,
        show_descriptions: true,
        show_prep_time: true,
    },
    branding: {
        logo_position: 'start',
        banner_image_path: null,
        banner_title: { en: 'Chef Signature <script>alert(1)</script>', fr: 'Carte du Chef', ar: 'قائمة الشيف' },
        banner_subtitle: { en: 'Seasonal plates', fr: 'Plats de saison', ar: 'أطباق موسمية' },
    },
    sections: [
        { id: 'header', type: 'header', visible: true, show_logo: true, show_search: true, show_hours: true },
        { id: 'banner', type: 'banner', visible: true },
        { id: 'featured', type: 'featured_row', visible: true },
        { id: 'categories', type: 'category_nav', visible: true },
        { id: 'catalog', type: 'product_grid', visible: true },
        { id: 'footer', type: 'footer', visible: true },
    ],
    animations: {
        preset: 'none',
        duration_ms: 200,
    },
};

const sampleCategories: PublicMenuCategory[] = [
    {
        id: 1,
        name: { en: 'Mains', fr: 'Plats', ar: 'الأطباق الرئيسية' },
        description: { en: 'Cooked fresh', fr: 'Cuisine fraiche', ar: 'طازج يوميا' },
        image_path: null,
        products: [
            {
                uuid: 'prod-1',
                name: { en: 'Lamb Tagine', fr: 'Tajine Agneau', ar: 'طاجين لحم' },
                description: { en: 'Slow braised olives & saffron', fr: 'Olives et safran', ar: 'زيتون وزعفران' },
                base_price_minor: 185000,
                compare_at_price_minor: 210000,
                prep_time_minutes: 25,
                calories: 640,
                allergens: ['gluten'],
                tags: ['signature'],
                is_available: true,
                is_featured: true,
                images: [],
                variations: [
                    { id: 11, name: { en: 'Standard', fr: 'Standard', ar: 'عادي' }, pricing_mode: 'override', price_minor: 185000, price_delta_minor: null, is_default: true },
                    { id: 12, name: { en: 'Royal Platter', fr: 'Royal', ar: 'ملكي' }, pricing_mode: 'override', price_minor: 290000, price_delta_minor: null, is_default: false },
                ],
                extras: [
                    { id: 21, extra_group_name: null, name: { en: 'Harissa Dip', fr: 'Sauce Harissa', ar: 'صلصة هريسة' }, price_minor: 15000, max_quantity: 2 },
                ],
            },
        ],
    },
];

describe('Phase 4 Menu Studio & Public Engine UI', () => {
    beforeEach(() => {
        localStorage.clear();
        i18n.global.locale.value = 'en';
        applyDocumentLocale('en');
        setActivePinia(createPinia());
        vi.restoreAllMocks();
    });

    it('renders MenuRenderer securely without executing scripts and supports AR RTL & product modal', async () => {
        const wrapper = mount(MenuRenderer, {
            global: { plugins: [i18n] },
            props: {
                restaurant: {
                    slug: 'dar-el-yasmine',
                    name: 'Dar El Yasmine',
                    currency_code: 'DZD',
                    currency_minor_unit: 2,
                    default_locale: 'en',
                },
                menuName: { en: 'Main Menu', fr: 'Carte Principale', ar: 'القائمة الرئيسية' },
                config: sampleConfig,
                categories: sampleCategories,
                locale: 'ar',
            },
        });

        expect(wrapper.attributes('dir')).toBe('rtl');
        expect(wrapper.find('script').exists()).toBe(false);
        expect(wrapper.text()).toContain('طاجين لحم');

        await wrapper.find('article').trigger('click');
        expect(wrapper.find('[role="dialog"]').exists()).toBe(true);
        expect(wrapper.text()).toContain('صلصة هريسة');
    });

    it('loads MenuStudioView, updates sections/theme, saves draft, publishes, and handles API errors', async () => {
        const router = makeStudioRouter('/app/menus/10/studio');
        await router.isReady();

        const getSpy = vi.spyOn(api, 'get').mockResolvedValue({
            data: {
                menu: {
                    id: 10,
                    uuid: 'menu-uuid-10',
                    restaurant_id: 1,
                    theme_id: 1,
                    name: { en: 'Summer Menu', fr: 'Menu Ete', ar: 'قائمة الصيف' },
                    slug: 'summer-menu',
                    description: null,
                    is_default: true,
                    is_active: true,
                    status: 'draft',
                    display_mode: 'standard',
                    default_locale: 'en',
                    availability_schedule: null,
                    seo_meta: null,
                    draft_config: JSON.parse(JSON.stringify(sampleConfig)),
                    published_config: null,
                    published_version: 0,
                    published_at: null,
                    versions: [{ id: 5, menu_id: 10, version_number: 1, config_json: sampleConfig, change_summary: 'Init', is_published: false, created_at: '2026-12-18' }],
                },
                menu_categories: [
                    { id: 1, category_id: 1, sort_order: 1, is_visible: true, category: { id: 1, name: { en: 'Mains' } } },
                ],
                menu_products: [
                    { id: 1, product_id: 1, category_id: 1, sort_order: 1, is_visible: true, is_featured: true, product: sampleCategories[0].products[0] },
                ],
                themes: [
                    { id: 1, code: 'atelier_editorial', name: 'Atelier Editorial', description: 'Warm', tier: 'standard', allowed_for_plan: true, default_schema: sampleConfig },
                    { id: 2, code: 'bistro_noir', name: 'Bistro Noir', description: 'Dark pro', tier: 'pro', allowed_for_plan: false, default_schema: { ...sampleConfig, tier: 'pro' } },
                ],
            },
        } as any);

        const patchSpy = vi.spyOn(api, 'patch').mockResolvedValue({
            data: { data: { id: 10, slug: 'summer-menu', status: 'draft', name: { en: 'Summer Menu' }, draft_config: sampleConfig } },
        } as any);

        const postSpy = vi.spyOn(api, 'post').mockResolvedValue({
            data: { data: { id: 10, slug: 'summer-menu', status: 'published', name: { en: 'Summer Menu' }, draft_config: sampleConfig } },
        } as any);

        const wrapper = mount(MenuStudioView, {
            global: { plugins: [i18n, router] },
        });
        await flushPromises();

        expect(getSpy).toHaveBeenCalledWith('/restaurant/menus/10');
        expect(wrapper.text()).toContain('Atelier Editorial');
        expect(wrapper.text()).toContain('Pro Plan Theme');
        expect(wrapper.text()).toContain('Lamb Tagine');

        const saveBtn = wrapper.findAll('button').find((b) => b.text().includes('Save Draft'));
        expect(saveBtn).toBeDefined();
        await saveBtn!.trigger('click');
        await flushPromises();
        expect(patchSpy).toHaveBeenCalledWith('/restaurant/menus/10/draft', expect.objectContaining({ draft_config: expect.any(Object) }));

        const publishBtn = wrapper.findAll('button').find((b) => b.text().includes('Publish Menu'));
        expect(publishBtn).toBeDefined();
        await publishBtn!.trigger('click');
        await flushPromises();
        expect(postSpy).toHaveBeenCalledWith('/restaurant/menus/10/publish', expect.any(Object));

        patchSpy.mockRejectedValueOnce({ response: { data: { message: 'Quota exceeded' } } });
        await saveBtn!.trigger('click');
        await flushPromises();
        expect(wrapper.text()).toContain('Quota exceeded');
    });

    it('shows 404 unavailable state in PublicMenuView when menu cannot be resolved', async () => {
        const router = makeStudioRouter('/m/missing-rest/draft-menu');
        await router.isReady();

        vi.spyOn(api, 'get').mockRejectedValueOnce({ response: { status: 404 } });

        const wrapper = mount(PublicMenuView, {
            global: { plugins: [i18n, router] },
        });
        await flushPromises();

        expect(wrapper.text()).toContain('Menu Unavailable');
    });

    it('loads RestaurantMenusView menu cards and handles quota/API errors cleanly', async () => {
        const router = makeStudioRouter('/app/menus');
        await router.isReady();

        vi.spyOn(api, 'get').mockImplementation((url: string) => {
            if (url === '/restaurant/menus') {
                return Promise.resolve({
                    data: {
                        data: [
                            {
                                id: 10,
                                uuid: 'm-10',
                                restaurant_id: 1,
                                theme_id: 1,
                                name: { en: 'Main Card', fr: 'Carte Principale', ar: 'القائمة' },
                                slug: 'main-card',
                                is_default: true,
                                is_active: true,
                                status: 'published',
                                display_mode: 'standard',
                                default_locale: 'en',
                                theme: { id: 1, code: 'atelier_editorial', name: 'Atelier Editorial' },
                                versions_count: 2,
                                menu_categories_count: 3,
                                menu_products_count: 8,
                            },
                        ],
                    },
                } as any);
            }
            return Promise.resolve({ data: { data: [] } } as any);
        });

        vi.spyOn(api, 'post').mockRejectedValueOnce({
            response: { data: { message: 'Menu limit reached for current plan.' } },
        });

        const wrapper = mount(RestaurantMenusView, {
            global: { plugins: [i18n, router] },
        });
        await flushPromises();

        expect(wrapper.text()).toContain('Main Card');
        const dupBtn = wrapper.findAll('button').find((b) => b.text().includes('Duplicate'));
        expect(dupBtn).toBeDefined();
        await dupBtn!.trigger('click');
        await flushPromises();
        expect(wrapper.text()).toContain('Menu limit reached for current plan.');
    });
});
