import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import PublicShellView from '@/views/PublicShellView.vue';
import FeaturesView from '@/views/FeaturesView.vue';
import PricingView from '@/views/PricingView.vue';
import DemosView from '@/views/DemosView.vue';
import AboutView from '@/views/AboutView.vue';
import ContactView from '@/views/ContactView.vue';
import LegalView from '@/views/LegalView.vue';
import TenantLoginView from '@/views/TenantLoginView.vue';
import RegisterRestaurantView from '@/views/RegisterRestaurantView.vue';
import DeveloperLoginView from '@/views/DeveloperLoginView.vue';
import AppDashboardStubView from '@/views/AppDashboardStubView.vue';
import DeveloperOverviewView from '@/views/developer/DeveloperOverviewView.vue';
import DeveloperRestaurantsView from '@/views/developer/DeveloperRestaurantsView.vue';
import DeveloperSubscriptionsView from '@/views/developer/DeveloperSubscriptionsView.vue';
import DeveloperPaymentsView from '@/views/developer/DeveloperPaymentsView.vue';
import DeveloperUsersView from '@/views/developer/DeveloperUsersView.vue';
import DeveloperAuditView from '@/views/developer/DeveloperAuditView.vue';
import DeveloperSupportView from '@/views/developer/DeveloperSupportView.vue';
import DeveloperSettingsView from '@/views/developer/DeveloperSettingsView.vue';

export const router = createRouter({
    history: createWebHistory(),
    routes: [
        { path: '/', name: 'home', component: PublicShellView },
        { path: '/features', name: 'features', component: FeaturesView },
        { path: '/pricing', name: 'pricing', component: PricingView },
        { path: '/demos', name: 'demos', component: DemosView },
        { path: '/about', name: 'about', component: AboutView },
        { path: '/contact', name: 'contact', component: ContactView },
        { path: '/terms', name: 'terms', component: LegalView },
        { path: '/privacy', name: 'privacy', component: LegalView },

        { path: '/login', name: 'login', component: TenantLoginView },
        { path: '/register', name: 'register', component: RegisterRestaurantView },
        { path: '/developer/login', name: 'developer.login', component: DeveloperLoginView },

        {
            path: '/app',
            name: 'app.dashboard',
            component: AppDashboardStubView,
            meta: { requiresTenantAuth: true },
        },
        {
            path: '/developer',
            name: 'developer.dashboard',
            component: DeveloperOverviewView,
            meta: { requiresDeveloperAuth: true },
        },
        {
            path: '/developer/restaurants',
            name: 'developer.restaurants',
            component: DeveloperRestaurantsView,
            meta: { requiresDeveloperAuth: true },
        },
        {
            path: '/developer/subscriptions',
            name: 'developer.subscriptions',
            component: DeveloperSubscriptionsView,
            meta: { requiresDeveloperAuth: true },
        },
        {
            path: '/developer/payments',
            name: 'developer.payments',
            component: DeveloperPaymentsView,
            meta: { requiresDeveloperAuth: true },
        },
        {
            path: '/developer/users',
            name: 'developer.users',
            component: DeveloperUsersView,
            meta: { requiresDeveloperAuth: true },
        },
        {
            path: '/developer/audit',
            name: 'developer.audit',
            component: DeveloperAuditView,
            meta: { requiresDeveloperAuth: true },
        },
        {
            path: '/developer/support',
            name: 'developer.support',
            component: DeveloperSupportView,
            meta: { requiresDeveloperAuth: true },
        },
        {
            path: '/developer/settings',
            name: 'developer.settings',
            component: DeveloperSettingsView,
            meta: { requiresDeveloperAuth: true },
        },
    ],
});

router.beforeEach((to) => {
    const auth = useAuthStore();

    if (to.meta.requiresTenantAuth && !auth.isTenantAuthenticated) {
        return { name: 'login' };
    }

    if (to.meta.requiresDeveloperAuth && !auth.isDeveloperAuthenticated) {
        return { name: 'developer.login' };
    }

    return true;
});
