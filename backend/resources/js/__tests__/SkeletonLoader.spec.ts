import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createRouter, createMemoryHistory } from 'vue-router';
import { i18n } from '@/i18n';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import PricingView from '@/views/PricingView.vue';
import { api } from '@/services/api';

describe('SkeletonLoader Shimmer Loading System', () => {
    beforeEach(() => {
        vi.restoreAllMocks();
    });

    it('renders all skeleton variants with shimmer classes and accessibility attributes', () => {
        for (const variant of ['cards', 'kpis', 'table', 'detail', 'kitchen', 'pos'] as const) {
            const w = mount(SkeletonLoader, { props: { variant, count: 4 } });
            const root = w.find('[data-skeleton-loader]');
            expect(root.exists()).toBe(true);
            expect(root.attributes('role')).toBe('status');
            expect(root.attributes('aria-busy')).toBe('true');
            expect(w.find('.ros-skeleton').exists()).toBe(true);
            w.unmount();
        }

        const darkW = mount(SkeletonLoader, { props: { variant: 'kitchen', dark: true } });
        expect(darkW.find('.ros-skeleton-dark').exists()).toBe(true);
        darkW.unmount();
    });

    it('shows SkeletonLoader while public plans are loading and replaces it once data resolves', async () => {
        let resolveRequest!: (val: unknown) => void;
        vi.spyOn(api, 'get').mockImplementation(
            () =>
                new Promise((resolve) => {
                    resolveRequest = resolve;
                }) as any
        );

        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/', component: { template: '<div />' } },
                { path: '/features', component: { template: '<div />' } },
                { path: '/demos', component: { template: '<div />' } },
                { path: '/pricing', component: PricingView },
                { path: '/downloads', component: { template: '<div />' } },
                { path: '/about', component: { template: '<div />' } },
                { path: '/creator', component: { template: '<div />' } },
                { path: '/contact', component: { template: '<div />' } },
                { path: '/login', component: { template: '<div />' } },
                { path: '/register', component: { template: '<div />' } },
                { path: '/developer/login', component: { template: '<div />' } },
                { path: '/terms', component: { template: '<div />' } },
                { path: '/privacy', component: { template: '<div />' } },
            ],
        });
        await router.push('/pricing');
        await router.isReady();

        const wrapper = mount(PricingView, { global: { plugins: [router, i18n] } });
        expect(wrapper.find('[data-skeleton-loader]').exists()).toBe(true);

        resolveRequest({
            data: {
                data: [
                    {
                        id: 1,
                        code: 'starter',
                        name: { en: 'Starter' },
                        description: { en: 'Core Restaurant Plan' },
                        price_monthly_formatted: '2,500 DZD',
                        price_yearly_formatted: '25,000 DZD',
                        is_featured: true,
                        trial_days: 14,
                        quotas: { max_menus: 3, max_products: 50, max_staff: 5, max_tables: 10 },
                    },
                ],
            },
        });
        await flushPromises();

        expect(wrapper.find('[data-skeleton-loader]').exists()).toBe(false);
        expect(wrapper.text()).toContain('Starter');
        wrapper.unmount();
    });
});
