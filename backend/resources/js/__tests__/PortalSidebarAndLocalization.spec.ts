import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import { i18n, applyDocumentLocale } from '@/i18n';
import RestaurantDashboardView from '@/views/restaurant/RestaurantDashboardView.vue';
import DeveloperOverviewView from '@/views/developer/DeveloperOverviewView.vue';
import FeaturesView from '@/views/FeaturesView.vue';
import { useAuthStore } from '@/stores/auth';
import { api } from '@/services/api';
import enMessages from '@/locales/en.json';
import frMessages from '@/locales/fr.json';
import arMessages from '@/locales/ar.json';

function makeTestRouter() {
    const stub = { template: '<div />' };
    const paths = [
        '/',
        '/features',
        '/demos',
        '/pricing',
        '/downloads',
        '/about',
        '/creator',
        '/contact',
        '/login',
        '/register',
        '/terms',
        '/privacy',
        '/app',
        '/app/orders',
        '/app/menus',
        '/app/catalog',
        '/app/tables',
        '/app/qr-codes',
        '/app/analytics',
        '/app/discounts',
        '/app/staff',
        '/app/profile',
        '/app/settings',
        '/app/billing',
        '/app/audit-logs',
        '/restaurant/kitchen',
        '/restaurant/pos',
        '/restaurant/pos/registers',
        '/restaurant/pos/orders',
        '/restaurant/pos/refunds',
        '/restaurant/signage',
        '/restaurant/invoices',
        '/restaurant/invoices/issue',
        '/restaurant/billing',
        '/restaurant/billing/history',
        '/developer',
        '/developer/login',
        '/developer/restaurants',
        '/developer/subscriptions',
        '/developer/payments',
        '/developer/users',
        '/developer/support',
        '/developer/audit',
        '/developer/settings',
    ];

    return createRouter({
        history: createMemoryHistory(),
        routes: paths.map((path) => ({ path, component: stub })),
    });
}

function flattenKeys(obj: Record<string, unknown>, prefix = ''): string[] {
    const out: string[] = [];
    for (const [k, v] of Object.entries(obj)) {
        const key = prefix ? `${prefix}.${k}` : k;
        if (v !== null && typeof v === 'object' && !Array.isArray(v)) {
            out.push(...flattenKeys(v as Record<string, unknown>, key));
        } else {
            out.push(key);
        }
    }
    return out.sort();
}

describe('Architectural Tree Sidebar, Fullscreen Toggle & Full EN/FR/AR Localization', () => {
    beforeEach(() => {
        localStorage.clear();
        i18n.global.locale.value = 'en';
        applyDocumentLocale('en');
        setActivePinia(createPinia());
        vi.restoreAllMocks();
    });

    it('renders collapsible tree PortalSidebar with permanent Hamza developer card and fullscreen toggle on Restaurant Dashboard', async () => {
        const router = makeTestRouter();
        await router.push('/app');
        await router.isReady();

        const auth = useAuthStore();
        auth.setTenantSession({
            token: 'test-token',
            user: { id: 1, uuid: 'u-1', name: 'Nadia Owner', email: 'nadia@dar.dz' } as any,
            restaurant: { id: 10, uuid: 'r-10', name: 'Dar El Yasmine', slug: 'dar-el-yasmine', status: 'active' } as any,
            role: 'restaurant_owner',
            permissions: ['restaurant.dashboard.view'],
            memberships: [],
        });
        vi.spyOn(auth, 'fetchTenantContext').mockResolvedValue(undefined as any);

        vi.spyOn(api, 'get').mockResolvedValue({
            data: {
                kpis: {
                    menus: 2,
                    categories: 6,
                    products: 28,
                    available_products: 25,
                    staff: 7,
                    tables: 12,
                    active_discounts: 3,
                    orders_today: 42,
                    revenue_today_minor: 540000,
                    revenue_today_formatted: '5 400 DZD',
                },
                quotas: {
                    limits: { max_menus: 5, max_categories: 20, max_products: 150, max_tables: 30, max_staff: 15 },
                    usage: { menus: 2, products: 28, tables: 12, staff: 7 },
                },
                subscription: { status: 'active', plan: { code: 'PRO', name: { en: 'Pro Plan', fr: 'Pro', ar: 'الباقة الاحترافية' } } },
            },
        } as any);

        const wrapper = mount(RestaurantDashboardView, { global: { plugins: [router, i18n] } });
        await flushPromises();

        const sidebar = wrapper.find('[data-portal-sidebar]');
        expect(sidebar.exists()).toBe(true);
        expect(sidebar.attributes('data-collapsed')).toBe('false');

        // Always-visible Developer Card linking to /creator
        const devCard = wrapper.find('[data-sidebar-developer-card]');
        expect(devCard.exists()).toBe(true);
        expect(devCard.text()).toContain('Hamza Boubakar Seddik');
        expect(devCard.find('a[href="/creator"]').exists()).toBe(true);

        // Fullscreen control button
        const fsBtn = wrapper.find('[data-fullscreen-toggle]');
        expect(fsBtn.exists()).toBe(true);
        expect(fsBtn.text()).toContain('Fullscreen');

        // Dashboard renders all module quick links & public restaurant site card
        const text = wrapper.text();
        expect(text).toContain('Your Live Website & Public Menu');
        expect(text).toContain('/m/dar-el-yasmine');
        expect(text).toContain('Open Restaurant Site');
        expect(text).toContain('All Platform Modules');
        expect(text).toContain('RestoFlow POS');
        expect(text).toContain('RestoFlow Kitchen');
        expect(text).toContain('Menu Studio');
        expect(text).toContain('4K TV Signage');
        expect(text).toContain('Dar El Yasmine');

        // Expand tree accordion group in expanded mode
        const groupBtn = sidebar.findAll('button[aria-expanded]').find((b) => b.text().includes('Orders & Terminals'));
        expect(groupBtn).toBeDefined();
        await groupBtn!.trigger('click');
        expect(sidebar.text()).toContain('RestoFlow POS');
        expect(sidebar.text()).toContain('Cash Registers');

        // Collapse sidebar to architectural icon rail and ensure developer card persists
        const collapseBtn = wrapper.find('[data-sidebar-collapse-btn]');
        await collapseBtn.trigger('click');
        expect(sidebar.attributes('data-collapsed')).toBe('true');
        expect(localStorage.getItem('ros_rest_sidebar_collapsed')).toBe('true');
        expect(wrapper.find('[data-sidebar-developer-card]').exists()).toBe(true);

        // Clicking group icon while collapsed toggles floating popover tree
        const collapsedGroupBtn = sidebar.findAll('button[aria-expanded]')[0];
        await collapsedGroupBtn.trigger('click');
        expect(collapsedGroupBtn.attributes('aria-expanded')).toBe('true');
    });

    it('switches Restaurant Dashboard and Developer Portal completely to Arabic RTL and French LTR', async () => {
        const router = makeTestRouter();
        await router.push('/developer');
        await router.isReady();

        const auth = useAuthStore();
        auth.setDeveloperSession({
            token: 'dev-token',
            user: { id: 1, uuid: 'd-1', name: 'Hamza Admin', email: 'boubakarseddikh@gmail.com' } as any,
            permissions: ['platform.dashboard.view'],
        });
        vi.spyOn(auth, 'fetchDeveloperContext').mockResolvedValue(undefined as any);
        vi.spyOn(api, 'get').mockImplementation(async (url: string) => {
            if (url === '/developer/dashboard') {
                return {
                    data: {
                        kpis: {
                            total_restaurants: 14,
                            pending_approvals: 2,
                            active_restaurants: 11,
                            suspended_restaurants: 1,
                            active_subscriptions: 11,
                            pending_payments: 3,
                            open_support_tickets: 1,
                            new_contact_inquiries: 2,
                            security_alerts_24h: 0,
                            estimated_mrr_formatted: '98 000 DZD',
                        },
                        recent_restaurants: [],
                        recent_audit_logs: [],
                    },
                } as any;
            }
            return { data: { status: 'healthy', database: { connected: true, driver: 'mysql' } } } as any;
        });

        // Switch to Arabic RTL
        i18n.global.locale.value = 'ar';
        applyDocumentLocale('ar');
        expect(document.documentElement.dir).toBe('rtl');
        expect(document.documentElement.lang).toBe('ar');

        const devWrapper = mount(DeveloperOverviewView, { global: { plugins: [router, i18n] } });
        await flushPromises();

        const arText = devWrapper.text();
        expect(arText).toContain('لوحة تحكم المطور');
        expect(arText).toContain('مطور المنصة');
        expect(arText).toContain('إجمالي المطاعم');
        expect(arText).toContain('مؤشرات صحة المنصة');
        expect(arText).toContain('ملء الشاشة');
        expect(arText).not.toContain('Platform Health Diagnostics');
        expect(arText).not.toContain('Total Restaurants');

        // Switch to French LTR
        i18n.global.locale.value = 'fr';
        applyDocumentLocale('fr');
        await flushPromises();
        expect(document.documentElement.dir).toBe('ltr');
        const frText = devWrapper.text();
        expect(frText).toContain('Console Plateforme Developpeur');
        expect(frText).toContain('Diagnostics Plateforme');
        expect(frText).toContain('Plein Ecran');
    });

    it('renders fullscreen control in PublicLayout', async () => {
        const router = makeTestRouter();
        await router.push('/features');
        await router.isReady();

        const wrapper = mount(FeaturesView, { global: { plugins: [router, i18n] } });
        await flushPromises();
        expect(wrapper.find('[data-fullscreen-toggle]').exists()).toBe(true);
    });

    it('maintains 100% key parity across en.json, fr.json, and ar.json with zero emojis', () => {
        const enKeys = flattenKeys(enMessages as Record<string, unknown>);
        const frKeys = flattenKeys(frMessages as Record<string, unknown>);
        const arKeys = flattenKeys(arMessages as Record<string, unknown>);

        expect(frKeys).toEqual(enKeys);
        expect(arKeys).toEqual(enKeys);

        const emojiRegex = /[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/u;
        expect(emojiRegex.test(JSON.stringify(enMessages))).toBe(false);
        expect(emojiRegex.test(JSON.stringify(frMessages))).toBe(false);
        expect(emojiRegex.test(JSON.stringify(arMessages))).toBe(false);
    });
});
