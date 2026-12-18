import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createMemoryHistory, createRouter } from 'vue-router';
import { applyDocumentLocale, i18n } from '@/i18n';
import Dish3DViewer from '@/components/menu/Dish3DViewer.vue';
import MenuRenderer from '@/components/menu/MenuRenderer.vue';
import DemosView from '@/views/DemosView.vue';
import { api } from '@/services/api';
import type { MenuStudioConfig, PublicMenuCategory } from '@/types';

const minimalConfig: MenuStudioConfig = {
    schema_version: 1,
    tier: 'standard',
    palette: {
        background: '#F8FAFC',
        surface: '#FFFFFF',
        primary: '#0F766E',
        accent: '#D97706',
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
        banner_title: { en: 'Les Jumelles Menu', fr: 'Carte Les Jumelles', ar: 'قائمة التوأم' },
        banner_subtitle: { en: 'Oran Seafood', fr: 'Fruits de mer Oran', ar: 'مأكولات بحرية وهران' },
    },
    sections: [
        { id: 'header', type: 'header', visible: true },
        { id: 'catalog', type: 'product_grid', visible: true },
    ],
    animations: { preset: 'none', duration_ms: 150 },
};

const sampleCategories: PublicMenuCategory[] = [
    {
        id: 1,
        name: { en: 'Seafood', fr: 'Poissons', ar: 'مأكولات بحرية' },
        description: { en: 'Daily catch', fr: 'Peche du jour', ar: 'صيد اليوم' },
        image_path: null,
        products: [
            {
                uuid: 'paella-3d-1',
                name: { en: 'Royal Paella', fr: 'Paella Royale', ar: 'بايلا ملكية' },
                description: { en: 'Saffron seafood platter', fr: 'Fruits de mer au safran', ar: 'طبق بحري بالزعفران' },
                base_price_minor: 280000,
                compare_at_price_minor: null,
                prep_time_minutes: 30,
                calories: 720,
                allergens: ['shellfish'],
                tags: ['signature'],
                is_available: true,
                is_featured: true,
                model_3d_path: '/models/les-jumelles-paella.glb',
                model_3d_poster_path: '/images/les-jumelles-paella.jpg',
                model_3d_config: { auto_rotate: true, scale: 1 },
                images: [{ path: '/images/les-jumelles-paella.jpg', alt_text: 'Royal Paella', is_primary: true }],
                variations: [],
                extras: [],
            },
        ],
    },
];

describe('3D Dish Visualization Suite', () => {
    beforeEach(() => {
        localStorage.clear();
        i18n.global.locale.value = 'en';
        applyDocumentLocale('en');
        setActivePinia(createPinia());
        vi.restoreAllMocks();
    });

    it('renders Dish3DViewer safely without WebGL, cycles controls, and blocks unsafe URLs', async () => {
        const wrapper = mount(Dish3DViewer, {
            global: { plugins: [i18n] },
            props: {
                modelUrl: '/models/les-jumelles-paella.glb',
                posterUrl: 'javascript:alert(1)',
                title: 'Royal Paella',
                autoRotate: true,
            },
        });

        expect(wrapper.text()).toContain(i18n.global.t('dish3d.badge_3d'));
        expect(wrapper.text()).toContain(i18n.global.t('dish3d.fallback_active'));
        expect(wrapper.find('img').exists()).toBe(false);

        await wrapper.find('[data-3d-rotate-btn]').trigger('click');
        expect(wrapper.text()).toContain(i18n.global.t('dish3d.lighting_warm'));
    });

    it('opens MenuRenderer product modal in 3D mode when model_3d_path exists and toggles to photo', async () => {
        const wrapper = mount(MenuRenderer, {
            global: { plugins: [i18n] },
            props: {
                restaurant: {
                    slug: 'les-jumelles',
                    name: 'Restaurant Les Jumelles',
                    currency_code: 'DZD',
                    currency_minor_unit: 2,
                    default_locale: 'en',
                },
                menuName: { en: 'Main Menu', fr: 'Carte Principale', ar: 'القائمة الرئيسية' },
                config: minimalConfig,
                categories: sampleCategories,
                locale: 'en',
            },
        });

        expect(wrapper.text()).toContain(i18n.global.t('dish3d.badge_3d'));
        await wrapper.find('article').trigger('click');

        expect(wrapper.find('[role="dialog"]').exists()).toBe(true);
        expect(wrapper.find('[data-3d-rotate-btn]').exists()).toBe(true);

        await wrapper.find('[data-view-photo-toggle]').trigger('click');
        expect(wrapper.find('[data-3d-rotate-btn]').exists()).toBe(false);

        await wrapper.find('[data-view-3d-toggle]').trigger('click');
        expect(wrapper.find('[data-3d-rotate-btn]').exists()).toBe(true);
    });

    it('renders DemosView 3D badge and opens 3D dish modal from /public/demos response', async () => {
        vi.spyOn(api, 'get').mockResolvedValue({
            data: {
                data: [
                    {
                        id: 2,
                        name: 'Restaurant Les Jumelles',
                        slug: 'les-jumelles',
                        city: 'Oran',
                        currency_code: 'DZD',
                        translations: null,
                        categories: sampleCategories,
                    },
                ],
            },
        });

        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/', component: { template: '<div />' } },
                { path: '/features', component: { template: '<div />' } },
                { path: '/pricing', component: { template: '<div />' } },
                { path: '/demos', component: DemosView },
                { path: '/apps', component: { template: '<div />' } },
                { path: '/developer', component: { template: '<div />' } },
                { path: '/about', component: { template: '<div />' } },
                { path: '/contact', component: { template: '<div />' } },
                { path: '/login', component: { template: '<div />' } },
                { path: '/register', component: { template: '<div />' } },
                { path: '/legal/terms', component: { template: '<div />' } },
                { path: '/legal/privacy', component: { template: '<div />' } },
                { path: '/m/:restaurantSlug/:menuSlug?', component: { template: '<div />' } },
            ],
        });
        await router.push('/demos');
        await router.isReady();

        const wrapper = mount(DemosView, {
            global: { plugins: [i18n, router] },
        });
        await flushPromises();

        expect(wrapper.text()).toContain('Royal Paella');
        expect(wrapper.text()).toContain(i18n.global.t('dish3d.badge_3d'));

        const dishBtn = wrapper.findAll('button').find((b) => b.text().includes('Royal Paella'));
        expect(dishBtn).toBeTruthy();
        await dishBtn!.trigger('click');

        expect(wrapper.find('[data-3d-rotate-btn]').exists()).toBe(true);
    });
});
