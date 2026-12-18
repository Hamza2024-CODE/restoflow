<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import {
    Building2,
    CheckSquare,
    CreditCard,
    FileText,
    LayoutDashboard,
    LifeBuoy,
    LogOut,
    Menu,
    Settings,
    ShieldCheck,
    Users,
    X,
} from 'lucide-vue-next';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import { useAuthStore } from '@/stores/auth';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const sidebarOpen = ref(false);

const navItems = [
    { to: '/developer', icon: LayoutDashboard, labelKey: 'dev.nav.overview' },
    { to: '/developer/restaurants', icon: Building2, labelKey: 'dev.nav.restaurants' },
    { to: '/developer/subscriptions', icon: CreditCard, labelKey: 'dev.nav.subscriptions' },
    { to: '/developer/payments', icon: CheckSquare, labelKey: 'dev.nav.payments' },
    { to: '/developer/users', icon: Users, labelKey: 'dev.nav.users' },
    { to: '/developer/audit', icon: FileText, labelKey: 'dev.nav.audit' },
    { to: '/developer/support', icon: LifeBuoy, labelKey: 'dev.nav.support' },
    { to: '/developer/settings', icon: Settings, labelKey: 'dev.nav.settings' },
];

onMounted(async () => {
    try {
        await auth.fetchDeveloperContext();
    } catch {
        await auth.logoutDeveloper();
        await router.push('/developer/login');
    }
});

async function handleLogout(): Promise<void> {
    await auth.logoutDeveloper();
    await router.push('/developer/login');
}
</script>

<template>
    <div class="flex min-h-screen bg-(--ros-bg-light) text-(--ros-text-primary)">
        <!-- Desktop Sidebar -->
        <aside class="hidden w-64 shrink-0 flex-col border-e border-slate-800 bg-(--ros-bg-dark) text-slate-100 lg:flex">
            <div class="flex items-center gap-2.5 border-b border-slate-800 px-5 py-4">
                <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-(--ros-primary) text-white">
                    <ShieldCheck class="h-5 w-5" />
                </span>
                <div>
                    <p class="text-sm font-bold text-white">Restaurant OS</p>
                    <p class="text-[11px] text-slate-400">Developer Plane</p>
                </div>
            </div>

            <nav class="flex-1 space-y-1 p-3">
                <RouterLink
                    v-for="item in navItems"
                    :key="item.to"
                    :to="item.to"
                    class="flex items-center gap-3 rounded-xl px-3.5 py-2.5 text-sm font-medium transition"
                    :class="route.path === item.to ? 'bg-(--ros-primary) text-white' : 'text-slate-300 hover:bg-slate-800 hover:text-white'"
                >
                    <component :is="item.icon" class="h-4 w-4 shrink-0" :stroke-width="1.8" />
                    <span>{{ t(item.labelKey) }}</span>
                </RouterLink>
            </nav>

            <div class="border-t border-slate-800 p-4">
                <p class="truncate text-xs font-semibold text-white">{{ auth.devUser?.name }}</p>
                <p class="truncate text-[11px] text-slate-400">{{ auth.devUser?.email }}</p>
                <button
                    type="button"
                    class="mt-3 inline-flex w-full items-center justify-center gap-2 rounded-xl border border-slate-700 bg-slate-800 px-3 py-2 text-xs font-semibold text-slate-100 transition hover:bg-slate-700"
                    @click="handleLogout"
                >
                    <LogOut class="h-3.5 w-3.5" />
                    <span>{{ t('nav.logout') }}</span>
                </button>
            </div>
        </aside>

        <!-- Mobile Drawer -->
        <div v-if="sidebarOpen" class="fixed inset-0 z-50 flex lg:hidden">
            <div class="w-64 bg-(--ros-bg-dark) p-4 text-slate-100">
                <div class="flex items-center justify-between pb-4">
                    <span class="text-sm font-bold text-white">Developer Plane</span>
                    <button type="button" @click="sidebarOpen = false"><X class="h-5 w-5" /></button>
                </div>
                <nav class="space-y-1">
                    <RouterLink
                        v-for="item in navItems"
                        :key="item.to"
                        :to="item.to"
                        class="flex items-center gap-3 rounded-xl px-3 py-2.5 text-sm font-medium"
                        :class="route.path === item.to ? 'bg-(--ros-primary) text-white' : 'text-slate-300'"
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
            <header class="flex items-center justify-between border-b border-(--ros-border) bg-white px-4 py-3 sm:px-6">
                <div class="flex items-center gap-3">
                    <button type="button" class="rounded-lg border border-(--ros-border) p-1.5 lg:hidden" @click="sidebarOpen = true">
                        <Menu class="h-5 w-5" />
                    </button>
                    <h1 class="text-base font-bold text-(--ros-text-primary) sm:text-lg">{{ t('dashboard.developer_heading') }}</h1>
                </div>
                <div class="flex items-center gap-2.5">
                    <LocaleSwitcher />
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-(--ros-border) px-3 py-1.5 text-xs font-semibold text-(--ros-text-primary) hover:bg-slate-50 lg:hidden"
                        @click="handleLogout"
                    >
                        <LogOut class="h-3.5 w-3.5" />
                    </button>
                </div>
            </header>

            <main class="flex-1 p-4 sm:p-6">
                <slot />
            </main>
        </div>
    </div>
</template>
