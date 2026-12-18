import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import { i18n, applyDocumentLocale } from '@/i18n';
import FeaturesView from '@/views/FeaturesView.vue';
import PricingView from '@/views/PricingView.vue';
import AboutView from '@/views/AboutView.vue';
import DeveloperProfileView from '@/views/DeveloperProfileView.vue';
import DemosView from '@/views/DemosView.vue';
import ContactView from '@/views/ContactView.vue';
import LegalView from '@/views/LegalView.vue';
import TenantLoginView from '@/views/TenantLoginView.vue';
import RegisterRestaurantView from '@/views/RegisterRestaurantView.vue';
import DeveloperLoginView from '@/views/DeveloperLoginView.vue';
import PublicShellView from '@/views/PublicShellView.vue';
import { api } from '@/services/api';

describe('Pill Navigation, Full-Screen Hero & Redesigned Auth/Portal Views', () => {
    beforeEach(() => {
        localStorage.clear();
        i18n.global.locale.value = 'en';
        applyDocumentLocale('en');
        setActivePinia(createPinia());
        vi.restoreAllMocks();
    });

    it('renders floating pill navigation bars and hides all programming terms from public features', async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/', component: PublicShellView },
                { path: '/features', component: FeaturesView },
                { path: '/demos', component: { template: '<div />' } },
                { path: '/pricing', component: { template: '<div />' } },
                { path: '/downloads', component: { template: '<div />' } },
                { path: '/about', component: { template: '<div />' } },
                { path: '/creator', component: DeveloperProfileView },
                { path: '/contact', component: { template: '<div />' } },
                { path: '/login', component: TenantLoginView },
                { path: '/register', component: RegisterRestaurantView },
                { path: '/developer/login', component: DeveloperLoginView },
                { path: '/terms', component: { template: '<div />' } },
                { path: '/privacy', component: { template: '<div />' } },
            ],
        });
        await router.push('/features');
        await router.isReady();

        const wrapper = mount(FeaturesView, { global: { plugins: [router, i18n] } });
        await flushPromises();

        expect(wrapper.find('nav[aria-label="Main Navigation"]').exists()).toBe(true);
        const mobileNav = wrapper.find('nav[aria-label="Mobile Bottom Navigation"]');
        expect(mobileNav.exists()).toBe(true);
        expect(mobileNav.text()).toContain('Menus');
        expect(mobileNav.text()).toContain('Suite');
        expect(mobileNav.text()).toContain('Plans');
        expect(mobileNav.text()).toContain('Portal');

        const text = wrapper.text();
        expect(text).toContain('Visual Menu Designer');
        expect(text).not.toContain('Sanctum');
        expect(text).not.toContain('Laravel');
        expect(text).not.toContain('JSON');
        expect(text).not.toContain('TypeScript');
        expect(text).not.toContain('Flutter');
    });

    it('mounts redesigned full-bleed Hero, TenantLogin, RegisterRestaurant, and DeveloperLogin views', async () => {
        vi.spyOn(api, 'get').mockResolvedValue({ data: { data: [] } } as any);

        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/', component: PublicShellView },
                { path: '/login', component: TenantLoginView },
                { path: '/register', component: RegisterRestaurantView },
                { path: '/developer/login', component: DeveloperLoginView },
                { path: '/features', component: { template: '<div />' } },
                { path: '/demos', component: { template: '<div />' } },
                { path: '/pricing', component: { template: '<div />' } },
                { path: '/downloads', component: { template: '<div />' } },
                { path: '/about', component: { template: '<div />' } },
                { path: '/creator', component: DeveloperProfileView },
                { path: '/contact', component: { template: '<div />' } },
                { path: '/terms', component: { template: '<div />' } },
                { path: '/privacy', component: { template: '<div />' } },
            ],
        });

        await router.push('/');
        await router.isReady();
        const hero = mount(PublicShellView, { global: { plugins: [router, i18n] } });
        await flushPromises();
        expect(hero.find('section.min-h-dvh.w-full').exists()).toBe(true);

        const login = mount(TenantLoginView, { global: { plugins: [router, i18n] } });
        expect(login.text()).toContain('Restaurant Portal Sign In');

        const reg = mount(RegisterRestaurantView, { global: { plugins: [router, i18n] } });
        expect(reg.text()).toContain('Register New Restaurant');

        const devLogin = mount(DeveloperLoginView, { global: { plugins: [router, i18n] } });
        expect(devLogin.text()).toContain('Developer Administration Portal');
    });

    it('renders glassmorphic surfaces, scroll progress track, and GSAP scroll animation targets across public pages', async () => {
        vi.spyOn(api, 'get').mockImplementation(async (url: string) => {
            if (url === '/public/plans') {
                return {
                    data: {
                        data: [
                            {
                                id: 1,
                                code: 'starter',
                                name: { en: 'Starter', fr: 'Starter', ar: 'البداية' },
                                description: { en: 'Core POS', fr: 'POS de base', ar: 'نظام أساسي' },
                                price_monthly_formatted: '2,500 DZD',
                                price_yearly_formatted: '25,000 DZD',
                                is_featured: true,
                                quotas: { max_menus: 3, max_products: 50, max_staff: 5, max_tables: 10 },
                            },
                        ],
                    },
                } as any;
            }
            if (url === '/public/demos') {
                return {
                    data: {
                        data: [
                            {
                                id: 1,
                                name: 'Atlas Kitchen',
                                slug: 'atlas-kitchen',
                                city: 'Algiers',
                                currency_code: 'DZD',
                                translations: { en: { name: 'Atlas Kitchen', description: 'Modern Algerian grill' } },
                                categories: [
                                    {
                                        id: 10,
                                        name: { en: 'Grills' },
                                        description: { en: 'Charcoal plates' },
                                        products: [
                                            {
                                                id: 100,
                                                uuid: 'p-100',
                                                name: { en: 'Mixed Lamb Platter' },
                                                description: { en: 'Grilled skewers' },
                                                base_price_minor: 185000,
                                                prep_time_minutes: 15,
                                                tags: ['halal'],
                                                variations: [],
                                                extras: [],
                                            },
                                        ],
                                    },
                                ],
                            },
                        ],
                    },
                } as any;
            }
            return { data: { data: [] } } as any;
        });

        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/', component: PublicShellView },
                { path: '/features', component: FeaturesView },
                { path: '/pricing', component: PricingView },
                { path: '/about', component: AboutView },
                { path: '/creator', component: DeveloperProfileView },
                { path: '/demos', component: DemosView },
                { path: '/contact', component: ContactView },
                { path: '/terms', component: LegalView },
                { path: '/privacy', component: LegalView },
                { path: '/downloads', component: { template: '<div />' } },
                { path: '/login', component: TenantLoginView },
                { path: '/register', component: RegisterRestaurantView },
                { path: '/developer/login', component: DeveloperLoginView },
            ],
        });

        await router.push('/');
        await router.isReady();

        const home = mount(PublicShellView, { global: { plugins: [router, i18n] } });
        await flushPromises();
        expect(home.find('[data-scroll-progress]').exists()).toBe(true);
        expect(home.find('[data-developer-showcase]').exists()).toBe(false);
        const siteFooter = home.find('[data-site-footer]');
        expect(siteFooter.exists()).toBe(true);
        expect(siteFooter.text()).toContain('Hamza Boubakar Seddik');
        expect(siteFooter.text()).toContain('Platform Creator');
        expect(siteFooter.text()).toContain('Developer Portal');
        expect(siteFooter.find('a[href="/creator"]').exists()).toBe(true);
        expect(siteFooter.find('a[href*="linkedin.com"]').exists()).toBe(true);
        expect(home.find('.ros-glass-pill').exists()).toBe(true);
        expect(home.find('.ros-glass').exists()).toBe(true);
        expect(home.find('.ros-glass-dark').exists()).toBe(true);
        expect(home.find('.scroll-reveal').exists()).toBe(true);
        expect(home.find('.scroll-stagger-group').exists()).toBe(true);
        expect(home.find('.scroll-parallax').exists()).toBe(true);
        home.unmount();

        await router.push('/creator');
        const creator = mount(DeveloperProfileView, { global: { plugins: [router, i18n] } });
        await flushPromises();
        expect(creator.find('[data-developer-showcase]').exists()).toBe(true);
        expect(creator.text()).toContain('Hamza Boubakar Seddik');
        creator.unmount();

        for (const [path, Comp] of [
            ['/pricing', PricingView],
            ['/about', AboutView],
            ['/demos', DemosView],
            ['/contact', ContactView],
            ['/terms', LegalView],
        ] as const) {
            await router.push(path);
            const w = mount(Comp as any, { global: { plugins: [router, i18n] } });
            await flushPromises();
            expect(w.find('.ros-glass').exists()).toBe(true);
            expect(w.find('.scroll-reveal').exists()).toBe(true);
            w.unmount();
        }
    });
});
