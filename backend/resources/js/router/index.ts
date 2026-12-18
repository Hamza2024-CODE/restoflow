import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import PublicShellView from '@/views/PublicShellView.vue';
import FeaturesView from '@/views/FeaturesView.vue';
import PricingView from '@/views/PricingView.vue';
import DemosView from '@/views/DemosView.vue';
import AboutView from '@/views/AboutView.vue';
import ContactView from '@/views/ContactView.vue';
import LegalView from '@/views/LegalView.vue';
import DeveloperProfileView from '@/views/DeveloperProfileView.vue';
import TenantLoginView from '@/views/TenantLoginView.vue';
import RegisterRestaurantView from '@/views/RegisterRestaurantView.vue';
import DeveloperLoginView from '@/views/DeveloperLoginView.vue';
import RestaurantDashboardView from '@/views/restaurant/RestaurantDashboardView.vue';
import RestaurantProfileView from '@/views/restaurant/RestaurantProfileView.vue';
import RestaurantStaffView from '@/views/restaurant/RestaurantStaffView.vue';
import RestaurantCatalogView from '@/views/restaurant/RestaurantCatalogView.vue';
import RestaurantDiscountsView from '@/views/restaurant/RestaurantDiscountsView.vue';
import RestaurantSettingsView from '@/views/restaurant/RestaurantSettingsView.vue';
import RestaurantBillingSupportView from '@/views/restaurant/RestaurantBillingSupportView.vue';
import RestaurantAuditLogsView from '@/views/restaurant/RestaurantAuditLogsView.vue';
import RestaurantMenusView from '@/views/restaurant/RestaurantMenusView.vue';
import MenuStudioView from '@/views/restaurant/MenuStudioView.vue';
import RestaurantTablesView from '@/views/restaurant/RestaurantTablesView.vue';
import RestaurantQrCodesView from '@/views/restaurant/RestaurantQrCodesView.vue';
import RestaurantOrdersView from '@/views/restaurant/RestaurantOrdersView.vue';
import KitchenDisplayView from '@/views/kitchen/KitchenDisplayView.vue';
import PosTerminalView from '@/views/pos/PosTerminalView.vue';
import PosRegisterView from '@/views/pos/PosRegisterView.vue';
import PosShiftView from '@/views/pos/PosShiftView.vue';
import PosSalesHistoryView from '@/views/pos/PosSalesHistoryView.vue';
import PosRefundView from '@/views/pos/PosRefundView.vue';
import InvoiceListView from '@/views/invoices/InvoiceListView.vue';
import InvoiceDetailsView from '@/views/invoices/InvoiceDetailsView.vue';
import InvoiceIssueView from '@/views/invoices/InvoiceIssueView.vue';
import CreditNoteView from '@/views/invoices/CreditNoteView.vue';
import SubscriptionOverviewView from '@/views/billing/SubscriptionOverviewView.vue';
import SubscriptionPlansView from '@/views/billing/SubscriptionPlansView.vue';
import BillingHistoryView from '@/views/billing/BillingHistoryView.vue';
import DownloadsView from '@/views/DownloadsView.vue';
import SignageManagementView from '@/views/signage/SignageManagementView.vue';
import TvDisplayView from '@/views/public/TvDisplayView.vue';
import RestaurantAnalyticsView from '@/views/restaurant/RestaurantAnalyticsView.vue';
import PublicMenuView from '@/views/public/PublicMenuView.vue';
import PublicQrResolveView from '@/views/public/PublicQrResolveView.vue';
import PublicOrderTrackingView from '@/views/public/PublicOrderTrackingView.vue';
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
        { path: '/downloads', name: 'downloads', component: DownloadsView },
        { path: '/about', name: 'about', component: AboutView },
        { path: '/creator', name: 'creator', component: DeveloperProfileView },
        { path: '/contact', name: 'contact', component: ContactView },
        { path: '/terms', name: 'terms', component: LegalView },
        { path: '/privacy', name: 'privacy', component: LegalView },
        { path: '/m/:restaurantSlug/:menuSlug?', name: 'public.menu', component: PublicMenuView },
        { path: '/q/:token', name: 'public.qr', component: PublicQrResolveView },
        { path: '/track/:trackingToken', name: 'public.track', component: PublicOrderTrackingView },
        { path: '/display/:token', name: 'public.display', component: TvDisplayView },

        { path: '/login', name: 'login', component: TenantLoginView },
        { path: '/register', name: 'register', component: RegisterRestaurantView },
        { path: '/developer/login', name: 'developer.login', component: DeveloperLoginView },

        // Restaurant Management Portal (Phase 3, 4, 5, 6 & 7)
        { path: '/app', name: 'app.dashboard', component: RestaurantDashboardView, meta: { requiresTenantAuth: true } },
        { path: '/app/orders', name: 'app.orders', component: RestaurantOrdersView, meta: { requiresTenantAuth: true } },
        { path: '/restaurant/kitchen', name: 'restaurant.kitchen', component: KitchenDisplayView, meta: { requiresTenantAuth: true } },
        { path: '/restaurant/pos', name: 'restaurant.pos', component: PosTerminalView, meta: { requiresTenantAuth: true } },
        { path: '/restaurant/pos/registers', name: 'restaurant.pos.registers', component: PosRegisterView, meta: { requiresTenantAuth: true } },
        { path: '/restaurant/pos/shifts/:sessionUuid?', name: 'restaurant.pos.shifts', component: PosShiftView, meta: { requiresTenantAuth: true } },
        { path: '/restaurant/pos/orders', name: 'restaurant.pos.orders', component: PosSalesHistoryView, meta: { requiresTenantAuth: true } },
        { path: '/restaurant/pos/refunds', name: 'restaurant.pos.refunds', component: PosRefundView, meta: { requiresTenantAuth: true } },
        { path: '/restaurant/invoices', name: 'restaurant.invoices', component: InvoiceListView, meta: { requiresTenantAuth: true } },
        { path: '/restaurant/invoices/issue', name: 'restaurant.invoices.issue', component: InvoiceIssueView, meta: { requiresTenantAuth: true } },
        { path: '/restaurant/invoices/:id', name: 'restaurant.invoices.show', component: InvoiceDetailsView, meta: { requiresTenantAuth: true } },
        { path: '/restaurant/invoices/:id/credit-note', name: 'restaurant.invoices.credit-note', component: CreditNoteView, meta: { requiresTenantAuth: true } },
        { path: '/restaurant/billing', name: 'restaurant.billing', component: SubscriptionOverviewView, meta: { requiresTenantAuth: true } },
        { path: '/restaurant/billing/plans', name: 'restaurant.billing.plans', component: SubscriptionPlansView, meta: { requiresTenantAuth: true } },
        { path: '/restaurant/billing/history', name: 'restaurant.billing.history', component: BillingHistoryView, meta: { requiresTenantAuth: true } },
        { path: '/restaurant/signage', name: 'restaurant.signage', component: SignageManagementView, meta: { requiresTenantAuth: true } },
        { path: '/app/analytics', name: 'app.analytics', component: RestaurantAnalyticsView, meta: { requiresTenantAuth: true } },
        { path: '/app/menus', name: 'app.menus', component: RestaurantMenusView, meta: { requiresTenantAuth: true } },
        { path: '/app/menus/:id/studio', name: 'app.menus.studio', component: MenuStudioView, meta: { requiresTenantAuth: true } },
        { path: '/app/catalog', name: 'app.catalog', component: RestaurantCatalogView, meta: { requiresTenantAuth: true } },
        { path: '/app/tables', name: 'app.tables', component: RestaurantTablesView, meta: { requiresTenantAuth: true } },
        { path: '/app/qr-codes', name: 'app.qr', component: RestaurantQrCodesView, meta: { requiresTenantAuth: true } },
        { path: '/app/staff', name: 'app.staff', component: RestaurantStaffView, meta: { requiresTenantAuth: true } },
        { path: '/app/discounts', name: 'app.discounts', component: RestaurantDiscountsView, meta: { requiresTenantAuth: true } },
        { path: '/app/profile', name: 'app.profile', component: RestaurantProfileView, meta: { requiresTenantAuth: true } },
        { path: '/app/settings', name: 'app.settings', component: RestaurantSettingsView, meta: { requiresTenantAuth: true } },
        { path: '/app/billing', name: 'app.billing', component: RestaurantBillingSupportView, meta: { requiresTenantAuth: true } },
        { path: '/app/audit-logs', name: 'app.audit', component: RestaurantAuditLogsView, meta: { requiresTenantAuth: true } },

        // Developer Portal (Phase 2)
        { path: '/developer', name: 'developer.dashboard', component: DeveloperOverviewView, meta: { requiresDeveloperAuth: true } },
        { path: '/developer/restaurants', name: 'developer.restaurants', component: DeveloperRestaurantsView, meta: { requiresDeveloperAuth: true } },
        { path: '/developer/subscriptions', name: 'developer.subscriptions', component: DeveloperSubscriptionsView, meta: { requiresDeveloperAuth: true } },
        { path: '/developer/payments', name: 'developer.payments', component: DeveloperPaymentsView, meta: { requiresDeveloperAuth: true } },
        { path: '/developer/users', name: 'developer.users', component: DeveloperUsersView, meta: { requiresDeveloperAuth: true } },
        { path: '/developer/audit', name: 'developer.audit', component: DeveloperAuditView, meta: { requiresDeveloperAuth: true } },
        { path: '/developer/support', name: 'developer.support', component: DeveloperSupportView, meta: { requiresDeveloperAuth: true } },
        { path: '/developer/settings', name: 'developer.settings', component: DeveloperSettingsView, meta: { requiresDeveloperAuth: true } },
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
