<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import {
    AlertTriangle,
    BarChart3,
    Building2,
    ClipboardList,
    CreditCard,
    Layers,
    LayoutDashboard,
    Maximize2,
    Menu,
    Minimize2,
    Moon,
    Settings,
    Sun,
} from 'lucide-vue-next';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import PortalSidebar, { type SidebarNavItem } from '@/components/PortalSidebar.vue';
import { useFullscreen } from '@/composables/useFullscreen';
import { useAuthStore } from '@/stores/auth';

const { t } = useI18n();
const router = useRouter();
const auth = useAuthStore();
const sidebarOpen = ref(false);
const darkTheme = ref(localStorage.getItem('ros_rest_theme') === 'dark');
const { isFullscreen, toggleFullscreen } = useFullscreen();

const navItems = computed<SidebarNavItem[]>(() => [
    {
        id: 'dashboard',
        to: '/app',
        icon: LayoutDashboard,
        labelKey: 'rest.nav.dashboard',
    },
    {
        id: 'operations',
        icon: ClipboardList,
        labelKey: 'sidebar.group_operations',
        children: [
            { to: '/app/orders', labelKey: 'rest.nav.orders' },
            { to: '/restaurant/kitchen', labelKey: 'rest.nav.kitchen' },
            { to: '/restaurant/pos', labelKey: 'rest.nav.pos' },
            { to: '/restaurant/pos/registers', labelKey: 'sidebar.pos_registers' },
            { to: '/restaurant/pos/orders', labelKey: 'sidebar.pos_history' },
            { to: '/restaurant/pos/refunds', labelKey: 'sidebar.pos_refunds' },
        ],
    },
    {
        id: 'menu_dining',
        icon: Layers,
        labelKey: 'sidebar.group_menu_dining',
        children: [
            { to: '/app/menus', labelKey: 'rest.nav.menus' },
            { to: '/app/catalog', labelKey: 'rest.nav.catalog' },
            { to: '/app/tables', labelKey: 'rest.nav.tables' },
            { to: '/app/qr-codes', labelKey: 'rest.nav.qr_codes' },
            { to: '/restaurant/signage', labelKey: 'rest.nav.signage' },
        ],
    },
    {
        id: 'finance',
        icon: CreditCard,
        labelKey: 'sidebar.group_finance',
        children: [
            { to: '/restaurant/invoices', labelKey: 'rest.nav.invoices' },
            { to: '/restaurant/invoices/issue', labelKey: 'sidebar.invoice_issue' },
            { to: '/restaurant/billing', labelKey: 'rest.nav.subscription_plans' },
            { to: '/restaurant/billing/history', labelKey: 'sidebar.billing_history' },
            { to: '/app/discounts', labelKey: 'rest.nav.discounts' },
        ],
    },
    {
        id: 'analytics',
        to: '/app/analytics',
        icon: BarChart3,
        labelKey: 'rest.nav.analytics',
    },
    {
        id: 'workspace',
        icon: Settings,
        labelKey: 'sidebar.group_workspace',
        children: [
            { to: '/app/staff', labelKey: 'rest.nav.staff' },
            { to: '/app/profile', labelKey: 'rest.nav.profile' },
            { to: '/app/settings', labelKey: 'rest.nav.settings' },
            { to: '/app/billing', labelKey: 'rest.nav.billing' },
            { to: '/app/audit-logs', labelKey: 'rest.nav.audit' },
        ],
    },
]);

function toggleTheme(): void {
    darkTheme.value = !darkTheme.value;
    localStorage.setItem('ros_rest_theme', darkTheme.value ? 'dark' : 'light');
}

onMounted(async () => {
    try {
        await auth.fetchTenantContext();
    } catch {
        await auth.logoutTenant();
        await router.push('/login');
    }
});

async function handleLogout(): Promise<void> {
    await auth.logoutTenant();
    await router.push('/login');
}
</script>

<template>
    <div
        class="flex min-h-screen w-full transition-colors duration-200"
        :class="darkTheme ? 'dark bg-[#0B0F19] text-slate-100' : 'bg-[#F1F5F9] text-(--ros-text-primary)'"
    >
        <PortalSidebar
            :items="navItems"
            :workspace-title="auth.activeRestaurant?.name || t('brand.name')"
            :workspace-subtitle="t('sidebar.restaurant_command')"
            :user-name="auth.tenantUser?.name || t('dashboard.tenant_heading')"
            :user-email="auth.tenantUser?.email || ''"
            :brand-icon="Building2"
            :mobile-open="sidebarOpen"
            home-to="/"
            storage-key="ros_rest_sidebar_collapsed"
            @update:mobile-open="sidebarOpen = $event"
            @logout="handleLogout"
        />

        <div class="flex min-w-0 flex-1 flex-col">
            <!-- Floating Top Control Header -->
            <header class="sticky top-0 z-30 px-4 pt-3 sm:px-6">
                <div
                    class="flex items-center justify-between gap-3 rounded-2xl border px-4 py-2.5 backdrop-blur-xl transition-colors"
                    :class="
                        darkTheme
                            ? 'border-white/10 bg-slate-900/80 text-white shadow-lg shadow-slate-950/40'
                            : 'ros-glass-pill text-(--ros-text-primary)'
                    "
                >
                    <div class="flex min-w-0 items-center gap-3">
                        <button
                            type="button"
                            class="rounded-xl border border-(--ros-border) p-2 lg:hidden dark:border-slate-700"
                            @click="sidebarOpen = true"
                        >
                            <Menu class="h-4 w-4" />
                        </button>
                        <div class="min-w-0">
                            <h1 class="truncate text-sm font-bold sm:text-base">{{ t('dashboard.tenant_heading') }}</h1>
                            <p v-if="auth.activeRestaurant?.slug" class="truncate font-mono text-[11px] opacity-65">
                                {{ auth.activeRestaurant.slug }}
                            </p>
                        </div>
                    </div>

                    <div class="flex shrink-0 items-center gap-2">
                        <button
                            type="button"
                            data-fullscreen-toggle
                            :aria-label="isFullscreen ? t('common.fullscreen_exit') : t('common.fullscreen_enter')"
                            :title="isFullscreen ? t('common.fullscreen_exit') : t('common.fullscreen_enter')"
                            class="inline-flex items-center gap-1.5 rounded-xl border px-2.5 py-1.5 text-xs font-semibold transition"
                            :class="
                                darkTheme
                                    ? 'border-slate-700 bg-slate-800 text-slate-100 hover:border-teal-400'
                                    : 'border-(--ros-border) bg-white text-(--ros-text-primary) hover:border-(--ros-primary)'
                            "
                            @click="toggleFullscreen"
                        >
                            <Minimize2 v-if="isFullscreen" class="h-3.5 w-3.5 text-teal-500" />
                            <Maximize2 v-else class="h-3.5 w-3.5 text-(--ros-primary)" />
                            <span class="hidden md:inline">
                                {{ isFullscreen ? t('common.fullscreen_exit') : t('common.fullscreen_enter') }}
                            </span>
                        </button>

                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl border px-2.5 py-1.5 text-xs font-semibold transition"
                            :class="
                                darkTheme
                                    ? 'border-slate-700 bg-slate-800 text-slate-100 hover:border-amber-400'
                                    : 'border-(--ros-border) bg-white text-(--ros-text-primary) hover:border-(--ros-primary)'
                            "
                            @click="toggleTheme"
                        >
                            <Sun v-if="darkTheme" class="h-3.5 w-3.5 text-(--ros-warning)" />
                            <Moon v-else class="h-3.5 w-3.5 text-(--ros-primary)" />
                            <span class="hidden sm:inline">{{ darkTheme ? t('rest.theme_light') : t('rest.theme_dark') }}</span>
                        </button>

                        <div class="text-(--ros-text-primary)">
                            <LocaleSwitcher />
                        </div>
                    </div>
                </div>
            </header>

            <div
                v-if="auth.activeRestaurant && auth.activeRestaurant.status !== 'active' && auth.activeRestaurant.status !== 'approved'"
                class="mx-4 mt-3 flex items-center gap-2 rounded-2xl border border-amber-300/60 bg-amber-50 px-4 py-2.5 text-xs font-medium text-amber-900 sm:mx-6"
            >
                <AlertTriangle class="h-4 w-4 shrink-0 text-(--ros-warning)" />
                <span>{{ t('rest.status_pending') }} ({{ auth.activeRestaurant.status }})</span>
            </div>

            <main class="flex-1 p-4 sm:p-6">
                <slot :dark-theme="darkTheme" />
            </main>
        </div>
    </div>
</template>
