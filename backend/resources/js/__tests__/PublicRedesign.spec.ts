import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import { i18n, applyDocumentLocale } from '@/i18n';
import FeaturesView from '@/views/FeaturesView.vue';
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
});
