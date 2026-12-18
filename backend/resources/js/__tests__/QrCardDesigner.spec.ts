import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createMemoryHistory, createRouter } from 'vue-router';
import { applyDocumentLocale, i18n } from '@/i18n';
import QrBrandedCard from '@/components/qr/QrBrandedCard.vue';
import RestaurantQrCodesView from '@/views/restaurant/RestaurantQrCodesView.vue';
import { api } from '@/services/api';
import type { QrCodeRecord, RestaurantSummary } from '@/types';

const sampleRestaurant: RestaurantSummary = {
    id: 3,
    uuid: 'rest-les-jumelles',
    slug: 'les-jumelles',
    name: 'Restaurant Les Jumelles',
    translations: {
        en: { name: 'Restaurant Les Jumelles', description: 'Seafront Algerian Dining' },
        fr: { name: 'Restaurant Les Jumelles', description: 'Gastronomie Front de Mer' },
        ar: { name: 'مطعم التوأم', description: 'مأكولات جزائرية وإطلالة بحرية' },
    },
    email: 'contact@lesjumelles.local',
    phone: '0770 18 99 10',
    address_line: '19 Rue Larbi Bentayeb',
    city: 'Oran',
    logo_path: null,
    cover_path: '/images/les-jumelles-banner.jpg',
    metadata: {
        cuisine_type: 'Poissons & Gastronomie Front de Mer',
    },
    country_code: 'DZ',
    currency_code: 'DZD',
    currency_minor_unit: 2,
    default_locale: 'fr',
    timezone: 'Africa/Algiers',
    status: 'active',
    created_at: null,
};

const sampleQr: QrCodeRecord = {
    id: 10,
    uuid: 'qr-table-1',
    qr_type: 'table',
    label: 'Table T-01 — Terrasse',
    token: 'a'.repeat(64),
    target_path: `/q/${'a'.repeat(64)}`,
    svg_preview: '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 10 10"><rect width="10" height="10" /></svg>',
    scan_count: 14,
    last_scanned_at: null,
    is_active: true,
    revoked_at: null,
    table: { id: 1, code: 'T-01', name: { en: 'Terrace 01' }, zone: 'Front de Mer', capacity: 4, status: 'available', is_active: true },
    menu: { id: 2, slug: 'carte-les-jumelles', name: { en: 'Main Menu', fr: 'Carte Principale', ar: 'القائمة الرئيسية' }, status: 'published' },
};

describe('Restaurant Branded QR Card Studio', () => {
    beforeEach(() => {
        localStorage.clear();
        i18n.global.locale.value = 'en';
        applyDocumentLocale('en');
        setActivePinia(createPinia());
        vi.restoreAllMocks();
    });

    it('renders QrBrandedCard with restaurant identity, initials emblem, table details, AR RTL and blocks unsafe URLs', async () => {
        i18n.global.locale.value = 'ar';
        const wrapper = mount(QrBrandedCard, {
            global: { plugins: [i18n] },
            props: {
                qr: sampleQr,
                restaurant: { ...sampleRestaurant, logo_path: 'javascript:alert(1)' },
                menuPalette: {
                    primary: '#0B3954',
                    accent: '#0D9488',
                    surface: '#FFFFFF',
                    background: '#F0FDFA',
                    text: '#0F172A',
                    muted: '#475569',
                },
                preset: 'brand',
                format: 'tent',
                customNote: 'Wi-Fi: JumellesGuest',
            },
        });

        expect(wrapper.attributes('dir')).toBe('rtl');
        expect(wrapper.text()).toContain('مطعم التوأم');
        expect(wrapper.text()).toContain('T-01');
        expect(wrapper.text()).toContain('4 مقاعد');
        expect(wrapper.text()).toContain('Wi-Fi: JumellesGuest');
        expect(wrapper.html()).not.toContain('javascript:alert(1)');
    });

    it('opens branded QR studio modal from RestaurantQrCodesView and persists restaurant card preset', async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/app', component: { template: '<div />' } },
                { path: '/app/qr-codes', component: RestaurantQrCodesView },
                { path: '/app/tables', component: { template: '<div />' } },
                { path: '/app/menus', component: { template: '<div />' } },
                { path: '/app/catalog', component: { template: '<div />' } },
                { path: '/app/orders', component: { template: '<div />' } },
                { path: '/app/kitchen', component: { template: '<div />' } },
                { path: '/app/pos', component: { template: '<div />' } },
                { path: '/app/invoices', component: { template: '<div />' } },
                { path: '/app/signage', component: { template: '<div />' } },
                { path: '/app/staff', component: { template: '<div />' } },
                { path: '/app/discounts', component: { template: '<div />' } },
                { path: '/app/analytics', component: { template: '<div />' } },
                { path: '/app/profile', component: { template: '<div />' } },
                { path: '/app/settings', component: { template: '<div />' } },
                { path: '/app/billing', component: { template: '<div />' } },
                { path: '/app/audit-logs', component: { template: '<div />' } },
                { path: '/q/:token', component: { template: '<div />' } },
            ],
        });
        await router.push('/app/qr-codes');
        await router.isReady();

        vi.spyOn(api, 'get').mockImplementation((url: string) => {
            if (url === '/restaurant/qr-codes') {
                return Promise.resolve({ data: { data: [sampleQr] } } as any);
            }
            if (url === '/restaurant/profile') {
                return Promise.resolve({ data: { data: sampleRestaurant } } as any);
            }
            return Promise.resolve({ data: { data: [] } } as any);
        });

        const printSpy = vi.spyOn(window, 'print').mockImplementation(() => {});

        const wrapper = mount(RestaurantQrCodesView, {
            global: {
                plugins: [i18n, router],
                stubs: { Teleport: true },
            },
        });
        await flushPromises();

        expect(wrapper.text()).toContain('Restaurant Les Jumelles');
        expect(wrapper.text()).toContain('Table T-01 — Terrasse');

        await wrapper.find('[data-open-qr-studio]').trigger('click');
        expect(wrapper.find('[data-qr-branded-card]').exists()).toBe(true);

        await wrapper.find('[data-qr-preset="coastal_azure"]').trigger('click');
        await wrapper.find('[data-qr-format="banner"]').trigger('click');

        const savedRaw = localStorage.getItem('ros_qr_card_studio_les-jumelles');
        expect(savedRaw).toBeTruthy();
        expect(JSON.parse(savedRaw!).preset).toBe('coastal_azure');
        expect(JSON.parse(savedRaw!).format).toBe('banner');

        await wrapper.find('[data-print-card-now]').trigger('click');
        expect(printSpy).toHaveBeenCalledTimes(1);
    });
});
