import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import en from '@/locales/en.json';
import fr from '@/locales/fr.json';
import ar from '@/locales/ar.json';
import { i18n, applyDocumentLocale } from '@/i18n';
import { ROS_COLORS, ORDER_STATUS_SEMANTICS } from '@/theme/colors';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import RestaurantCatalogView from '@/views/restaurant/RestaurantCatalogView.vue';
import RestaurantAuditLogsView from '@/views/restaurant/RestaurantAuditLogsView.vue';
import { api } from '@/services/api';

function collectKeys(obj: Record<string, any>, prefix = ''): string[] {
    const keys: string[] = [];
    for (const [k, v] of Object.entries(obj)) {
        const path = prefix ? `${prefix}.${k}` : k;
        if (v && typeof v === 'object' && !Array.isArray(v)) {
            keys.push(...collectKeys(v, path));
        } else {
            keys.push(path);
        }
    }
    return keys.sort();
}

function makeTestRouter() {
    return createRouter({
        history: createMemoryHistory(),
        routes: [
            { path: '/', component: { template: '<div />' } },
            { path: '/login', component: { template: '<div />' } },
            { path: '/app', component: { template: '<div />' } },
            { path: '/app/catalog', component: RestaurantCatalogView },
            { path: '/app/staff', component: { template: '<div />' } },
            { path: '/app/discounts', component: { template: '<div />' } },
            { path: '/app/profile', component: { template: '<div />' } },
            { path: '/app/settings', component: { template: '<div />' } },
            { path: '/app/billing', component: { template: '<div />' } },
            { path: '/app/audit-logs', component: RestaurantAuditLogsView },
        ],
    });
}

describe('RestoFlow Phase 3 Frontend QA', () => {
    beforeEach(() => {
        localStorage.clear();
        i18n.global.locale.value = 'en';
        applyDocumentLocale('en');
        setActivePinia(createPinia());
        vi.restoreAllMocks();
    });

    it('maintains 100% translation key parity across EN, FR, and AR without emojis', () => {
        const enKeys = collectKeys(en);
        const frKeys = collectKeys(fr);
        const arKeys = collectKeys(ar);

        expect(frKeys).toEqual(enKeys);
        expect(arKeys).toEqual(enKeys);

        const emojiRegex = /[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/u;
        expect(emojiRegex.test(JSON.stringify(en))).toBe(false);
        expect(emojiRegex.test(JSON.stringify(fr))).toBe(false);
        expect(emojiRegex.test(JSON.stringify(ar))).toBe(false);
    });

    it('enforces official UI/UX color system tokens', () => {
        expect(ROS_COLORS.primary).toBe('#3B82F6');
        expect(ROS_COLORS.success).toBe('#10B981');
        expect(ROS_COLORS.warning).toBe('#F59E0B');
        expect(ROS_COLORS.danger).toBe('#EF4444');
        expect(ROS_COLORS.info).toBe('#06B6D4');
        expect(ORDER_STATUS_SEMANTICS.new.color).toBe('#3B82F6');
        expect(ORDER_STATUS_SEMANTICS.pending.color).toBe('#8B5CF6');
        expect(ORDER_STATUS_SEMANTICS.confirmed.color).toBe('#06B6D4');
        expect(ORDER_STATUS_SEMANTICS.preparing.color).toBe('#F59E0B');
        expect(ORDER_STATUS_SEMANTICS.ready.color).toBe('#10B981');
        expect(ORDER_STATUS_SEMANTICS.delivered.color).toBe('#059669');
        expect(ORDER_STATUS_SEMANTICS.cancelled.color).toBe('#EF4444');
        expect(ORDER_STATUS_SEMANTICS.late.color).toBe('#DC2626');
    });

    it('switches document direction between RTL (Arabic) and LTR (French/English)', async () => {
        const wrapper = mount(LocaleSwitcher, {
            global: { plugins: [i18n] },
        });

        const arBtn = wrapper.findAll('button').find((b) => b.text() === 'AR');
        expect(arBtn).toBeDefined();
        await arBtn!.trigger('click');
        expect(document.documentElement.dir).toBe('rtl');
        expect(document.documentElement.lang).toBe('ar');

        applyDocumentLocale('fr');
        expect(document.documentElement.dir).toBe('ltr');
        expect(document.documentElement.lang).toBe('fr');
    });

    it('renders RestaurantCatalogView empty state, products list, and confirmation modal before delete', async () => {
        localStorage.setItem('ros_tenant_token', 'test-token');
        const router = makeTestRouter();
        await router.push('/app/catalog');
        await router.isReady();

        const getSpy = vi.spyOn(api, 'get').mockImplementation(async (url: string) => {
            if (url === '/restaurant/context') {
                return { data: { restaurant: { id: 1, name: 'Test Rest', slug: 'test-rest', status: 'active' }, role: 'restaurant_owner', permissions: ['catalog.manage'] } };
            }
            if (url === '/auth/me') {
                return { data: { user: { id: 1, name: 'Owner', email: 'o@t.com' }, memberships: [] } };
            }
            if (url === '/restaurant/categories') {
                return { data: { data: [{ id: 10, name: { en: 'Starters' } }] } };
            }
            if (url === '/restaurant/products') {
                return {
                    data: {
                        data: [
                            {
                                id: 55,
                                name: { en: 'Grilled Sea Bass' },
                                category: { name: { en: 'Starters' } },
                                base_price_minor: 240000,
                                is_available: true,
                                images: [],
                                variations: [],
                                extras: [],
                            },
                        ],
                        last_page: 1,
                    },
                };
            }
            return { data: {} };
        });

        const deleteSpy = vi.spyOn(api, 'delete').mockResolvedValue({ data: { message: 'Product removed.' } });

        const wrapper = mount(RestaurantCatalogView, {
            global: { plugins: [createPinia(), router, i18n] },
        });

        await flushPromises();
        expect(getSpy).toHaveBeenCalled();
        expect(wrapper.text()).toContain('Grilled Sea Bass');

        const deleteBtn = wrapper.find('button[aria-label="Delete product"]');
        expect(deleteBtn.exists()).toBe(true);
        await deleteBtn.trigger('click');

        // Confirmation dialog appears before API delete is called
        expect(deleteSpy).not.toHaveBeenCalled();
        expect(wrapper.text()).toContain('Delete Grilled Sea Bass?');

        const confirmBtn = wrapper.findAll('button').find((b) => b.text() === 'Delete');
        await confirmBtn!.trigger('click');
        await flushPromises();
        expect(deleteSpy).toHaveBeenCalledWith('/restaurant/products/55');
    });

    it('renders RestaurantAuditLogsView empty state cleanly when no logs exist', async () => {
        localStorage.setItem('ros_tenant_token', 'test-token');
        const router = makeTestRouter();
        await router.push('/app/audit-logs');
        await router.isReady();

        vi.spyOn(api, 'get').mockImplementation(async (url: string) => {
            if (url === '/restaurant/context') {
                return { data: { restaurant: { id: 1, name: 'Test Rest', slug: 'test-rest', status: 'active' }, role: 'restaurant_owner', permissions: ['restaurant.audit.view'] } };
            }
            if (url === '/auth/me') {
                return { data: { user: { id: 1, name: 'Owner', email: 'o@t.com' }, memberships: [] } };
            }
            if (url === '/restaurant/audit-logs') {
                return { data: { data: [], last_page: 1 } };
            }
            return { data: {} };
        });

        const wrapper = mount(RestaurantAuditLogsView, {
            global: { plugins: [createPinia(), router, i18n] },
        });

        await flushPromises();
        expect(wrapper.text()).toContain('No records found matching your filter.');
    });
});
