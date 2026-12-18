<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import {
    AlertTriangle,
    Armchair,
    BarChart3,
    Building2,
    Calculator,
    ChefHat,
    ClipboardList,
    CreditCard,
    FileText,
    Layers,
    LayoutDashboard,
    LogOut,
    Menu,
    Moon,
    Percent,
    QrCode,
    Receipt,
    Settings,
    SlidersHorizontal,
    Sun,
    Tv,
    Users,
    Utensils,
    X,
} from 'lucide-vue-next';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import { useAuthStore } from '@/stores/auth';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const sidebarOpen = ref(false);
const darkTheme = ref(localStorage.getItem('ros_rest_theme') === 'dark');

const navItems = [
    { to: '/app', icon: LayoutDashboard, labelKey: 'rest.nav.dashboard' },
    { to: '/app/orders', icon: ClipboardList, labelKey: 'rest.nav.orders' },
    { to: '/restaurant/pos', icon: Calculator, labelKey: 'rest.nav.pos' },
    { to: '/restaurant/invoices', icon: Receipt, labelKey: 'rest.nav.invoices' },
    { to: '/restaurant/kitchen', icon: ChefHat, labelKey: 'rest.nav.kitchen' },
    { to: '/restaurant/signage', icon: Tv, labelKey: 'rest.nav.signage' },
    { to: '/app/analytics', icon: BarChart3, labelKey: 'rest.nav.analytics' },
    { to: '/app/menus', icon: Layers, labelKey: 'rest.nav.menus' },
    { to: '/app/catalog', icon: Utensils, labelKey: 'rest.nav.catalog' },
    { to: '/app/tables', icon: Armchair, labelKey: 'rest.nav.tables' },
    { to: '/app/qr-codes', icon: QrCode, labelKey: 'rest.nav.qr_codes' },
    { to: '/app/staff', icon: Users, labelKey: 'rest.nav.staff' },
    { to: '/app/discounts', icon: Percent, labelKey: 'rest.nav.discounts' },
    { to: '/app/profile', icon: Building2, labelKey: 'rest.nav.profile' },
    { to: '/app/settings', icon: SlidersHorizontal, labelKey: 'rest.nav.settings' },
    { to: '/restaurant/billing', icon: CreditCard, labelKey: 'rest.nav.subscription_plans' },
    { to: '/app/billing', icon: CreditCard, labelKey: 'rest.nav.billing' },
    { to: '/app/audit-logs', icon: FileText, labelKey: 'rest.nav.audit' },
];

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
        class="flex min-h-screen transition-colors"
        :class="darkTheme ? 'bg-(--ros-bg-dark) text-slate-100' : 'bg-(--ros-bg-light) text-(--ros-text-primary)'"
    >
        <!-- Desktop Sidebar -->
        <aside
            class="hidden w-64 shrink-0 flex-col border-e lg:flex"
            :class="darkTheme ? 'border-slate-800 bg-slate-900 text-slate-100' : 'border-(--ros-border) bg-white text-(--ros-text-primary)'"
        >
            <div class="flex items-center gap-2.5 border-b px-5 py-4" :class="darkTheme ? 'border-slate-800' : 'border-(--ros-border)'">
                <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-(--ros-primary) text-white">
                    <Building2 class="h-5 w-5" />
                </span>
                <div class="min-w-0">
                    <p class="truncate text-sm font-bold">{{ auth.activeRestaurant?.name || 'Restaurant OS' }}</p>
                    <p class="truncate font-mono text-[11px] text-(--ros-text-secondary)">{{ auth.activeRole || 'member' }}</p>
                </div>
            </div>

            <nav class="flex-1 space-y-1 p-3">
                <RouterLink
                    v-for="item in navItems"
                    :key="item.to"
                    :to="item.to"
                    class="flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-sm font-medium transition"
                    :class="
                        route.path === item.to || (item.to !== '/app' && route.path.startsWith(item.to + '/'))
                            ? 'bg-(--ros-primary) text-white'
                            : darkTheme
                              ? 'text-slate-300 hover:bg-slate-800'
                              : 'text-(--ros-text-secondary) hover:bg-slate-100 hover:text-(--ros-text-primary)'
                    "
                >
                    <component :is="item.icon" class="h-4 w-4 shrink-0" :stroke-width="1.8" />
                    <span>{{ t(item.labelKey) }}</span>
                </RouterLink>
            </nav>

            <div class="border-t p-4" :class="darkTheme ? 'border-slate-800' : 'border-(--ros-border)'">
                <p class="truncate text-xs font-semibold">{{ auth.tenantUser?.name }}</p>
                <p class="truncate text-[11px] text-(--ros-text-secondary)">{{ auth.tenantUser?.email }}</p>
                <button
                    type="button"
                    class="mt-3 inline-flex w-full items-center justify-center gap-2 rounded-xl border px-3 py-2 text-xs font-semibold transition"
                    :class="darkTheme ? 'border-slate-700 bg-slate-800 text-slate-100 hover:bg-slate-700' : 'border-(--ros-border) hover:bg-slate-50'"
                    @click="handleLogout"
                >
                    <LogOut class="h-3.5 w-3.5" />
                    <span>{{ t('nav.logout') }}</span>
                </button>
            </div>
        </aside>

        <!-- Mobile Drawer -->
        <div v-if="sidebarOpen" class="fixed inset-0 z-50 flex lg:hidden">
            <div class="w-64 p-4" :class="darkTheme ? 'bg-slate-900 text-slate-100' : 'bg-white text-(--ros-text-primary)'">
                <div class="flex items-center justify-between pb-4">
                    <span class="truncate text-sm font-bold">{{ auth.activeRestaurant?.name }}</span>
                    <button type="button" @click="sidebarOpen = false"><X class="h-5 w-5" /></button>
                </div>
                <nav class="space-y-1">
                    <RouterLink
                        v-for="item in navItems"
                        :key="item.to"
                        :to="item.to"
                        class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium"
                        :class="route.path === item.to || (item.to !== '/app' && route.path.startsWith(item.to + '/')) ? 'bg-(--ros-primary) text-white' : ''"
                        @click="sidebarOpen = false"
                    >
                        <component :is="item.icon" class="h-4 w-4" />
                        <span>{{ t(item.labelKey) }}</span>
                    </RouterLink>
                </nav>
            </div>
            <div class="flex-1 bg-slate-950/60" @click="sidebarOpen = false" />
        </div>

        <div class="flex min-w-0 flex-1 flex-col">
            <header
                class="flex items-center justify-between border-b px-4 py-3 sm:px-6"
                :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'"
            >
                <div class="flex items-center gap-3">
                    <button type="button" class="rounded-lg border border-(--ros-border) p-1.5 lg:hidden" @click="sidebarOpen = true">
                        <Menu class="h-5 w-5" />
                    </button>
                    <div>
                        <h1 class="text-sm font-bold sm:text-base">{{ t('dashboard.tenant_heading') }}</h1>
                        <p class="font-mono text-[11px] text-(--ros-text-secondary)">{{ auth.activeRestaurant?.slug }}</p>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border px-2.5 py-1.5 text-xs font-semibold"
                        :class="darkTheme ? 'border-slate-700 bg-slate-800 text-slate-100' : 'border-(--ros-border) bg-white text-(--ros-text-primary)'"
                        @click="toggleTheme"
                    >
                        <Sun v-if="darkTheme" class="h-3.5 w-3.5 text-(--ros-warning)" />
                        <Moon v-else class="h-3.5 w-3.5 text-(--ros-primary)" />
                        <span class="hidden sm:inline">{{ darkTheme ? t('rest.theme_light') : t('rest.theme_dark') }}</span>
                    </button>
                    <div class="text-(--ros-text-primary)">
                        <LocaleSwitcher />
                    </div>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-lg border border-(--ros-border) px-2.5 py-1.5 text-xs font-semibold lg:hidden"
                        @click="handleLogout"
                    >
                        <LogOut class="h-3.5 w-3.5" />
                    </button>
                </div>
            </header>

            <div
                v-if="auth.activeRestaurant && auth.activeRestaurant.status !== 'active' && auth.activeRestaurant.status !== 'approved'"
                class="flex items-center gap-2 border-b border-amber-200 bg-amber-50 px-4 py-2.5 text-xs font-medium text-amber-900 sm:px-6"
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
