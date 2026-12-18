import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createRouter, createMemoryHistory } from 'vue-router';
import { i18n, applyDocumentLocale } from '@/i18n';
import DeveloperProfileCard from '@/components/DeveloperProfileCard.vue';
import AppDownloadSection from '@/components/AppDownloadSection.vue';
import { api } from '@/services/api';

describe('DeveloperProfileCard & AppDownloadSection', () => {
    beforeEach(() => {
        i18n.global.locale.value = 'en';
        applyDocumentLocale('en');
        vi.restoreAllMocks();
    });

    it('renders Hamza Boubakar Seddik developer info and all Connect With Me links cleanly', () => {
        const wrapper = mount(DeveloperProfileCard, {
            global: { plugins: [i18n] },
        });

        expect(wrapper.find('[data-developer-showcase]').exists()).toBe(true);
        expect(wrapper.text()).toContain('Hamza Boubakar Seddik');
        expect(wrapper.text()).toContain('Algeria · 2026');
        expect(wrapper.text()).toContain('AR · FR · EN');
        expect(wrapper.html()).toContain('mailto:boubakarseddikh@gmail.com');
        expect(wrapper.html()).toContain('https://www.linkedin.com/in/hamza-boubakare-seddike');
        expect(wrapper.html()).toContain('https://github.com/Hamza2024-CODE/hamza-Portfolio');
        expect(wrapper.html()).toContain('https://hamza-boubakare-seddike.gt.tc/?i=1');
    });

    it('displays clean Android and iOS app download cards without developer jargon', async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/downloads', component: { template: '<div />' } },
                { path: '/app', component: { template: '<div />' } },
                { path: '/restaurant/kitchen', component: { template: '<div />' } },
            ],
        });
        await router.push('/downloads');

        vi.spyOn(api, 'get').mockResolvedValue({
            data: {
                data: [
                    {
                        slug: 'restaurant-manager',
                        name: 'RestoFlow Manager',
                        package_id: 'com.restaurantos.manager',
                        version: '1.0.0',
                        min_android_sdk: 23,
                        apk_available: false,
                        status: 'source_ready_build_required',
                        download_url: null,
                        size_bytes: null,
                        sha256: null,
                        source_path: 'mobile/restaurant_manager',
                        pwa_start_url: '/app',
                        ios_support: 'Add to Home Screen (Safari PWA)',
                        supported_roles: ['restaurant_owner'],
                    },
                    {
                        slug: 'kitchen-display',
                        name: 'RestoFlow Kitchen',
                        package_id: 'com.restaurantos.kitchen',
                        version: '1.0.0',
                        min_android_sdk: 23,
                        apk_available: true,
                        status: 'apk_ready',
                        download_url: 'http://localhost/api/v1/public/apps/kitchen-display/download',
                        size_bytes: 1024,
                        sha256: 'abc',
                        source_path: 'mobile/kitchen_display',
                        pwa_start_url: '/restaurant/kitchen',
                        ios_support: 'Add to Home Screen (Safari PWA)',
                        supported_roles: ['kitchen_staff'],
                    },
                ],
            },
        } as any);

        const wrapper = mount(AppDownloadSection, { global: { plugins: [router, i18n] } });
        await flushPromises();

        expect(wrapper.find('[data-app-downloads]').exists()).toBe(true);
        expect(wrapper.text()).toContain('RestoFlow Manager');
        expect(wrapper.text()).toContain('RestoFlow Kitchen');
        expect(wrapper.text()).toContain('Web App Ready');
        expect(wrapper.text()).toContain('APK Available');
        expect(wrapper.text()).toContain('Android');
        expect(wrapper.text()).toContain('iOS');
        expect(wrapper.text()).not.toContain('Flutter');
        expect(wrapper.text()).not.toContain('SDK');
        expect(wrapper.text()).not.toContain('com.restaurantos');
        expect(wrapper.text()).not.toContain('kitchen_staff');
        expect(wrapper.text()).not.toContain('restaurant_owner');
        expect(wrapper.find('a[href*="kitchen-display/download"]').exists()).toBe(true);
    });
});
