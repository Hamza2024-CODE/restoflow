<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import {
    Building2,
    CheckSquare,
    CreditCard,
    FileText,
    Home,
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
    <div class="flex min-h-screen w-full bg-(--ros-bg-light) text-(--ros-text-primary)">
        <!-- Executive Dark Sidebar -->
        <aside class="hidden w-72 shrink-0 flex-col border-e border-slate-800 bg-[#0F172A] text-slate-100 lg:flex">
            <div class="flex items-center gap-3 border-b border-slate-800/80 px-6 py-5">
                <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-teal-600 text-white shadow-md shadow-teal-950/50">
                    <ShieldCheck class="h-5 w-5" />
                </span>
                <div>
                    <p class="text-sm font-bold tracking-tight text-white">RestoFlow OS</p>
                    <p class="font-mono text-[11px] text-emerald-400">Developer Command</p>
                </div>
            </div>

            <nav class="flex-1 space-y-1.5 px-4 py-5">
                <RouterLink
                    v-for="item in navItems"
                    :key="item.to"
                    :to="item.to"
                    class="flex items-center gap-3 rounded-full px-4 py-2.5 text-sm font-semibold transition-all"
                    :class="
                        route.path === item.to
                            ? 'bg-white text-[#0F172A] shadow-sm'
                            : 'text-slate-300 hover:bg-slate-800/80 hover:text-white'
                    "
                >
                    <component :is="item.icon" class="h-4 w-4 shrink-0" :stroke-width="2" />
                    <span class="truncate">{{ t(item.labelKey) }}</span>
                </RouterLink>
            </nav>

            <div class="space-y-3 border-t border-slate-800/80 p-5">
                <div class="rounded-2xl bg-slate-900/90 p-3.5">
                    <p class="truncate text-xs font-bold text-white">{{ auth.devUser?.name || 'Platform Owner' }}</p>
                    <p class="mt-0.5 truncate font-mono text-[11px] text-slate-400">{{ auth.devUser?.email }}</p>
                </div>
                <div class="flex gap-2">
                    <RouterLink
                        to="/"
                        class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-full border border-slate-700 bg-slate-900 px-3 py-2 text-xs font-semibold text-slate-200 transition hover:bg-slate-800"
                    >
                        <Home class="h-3.5 w-3.5" />
                        <span>Site</span>
                    </RouterLink>
                    <button
                        type="button"
                        class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-full border border-red-500/30 bg-red-500/10 px-3 py-2 text-xs font-semibold text-red-200 transition hover:bg-red-500/20"
                        @click="handleLogout"
                    >
                        <LogOut class="h-3.5 w-3.5" />
                        <span>{{ t('nav.logout') }}</span>
                    </button>
                </div>
            </div>
        </aside>

        <!-- Mobile Drawer -->
        <div v-if="sidebarOpen" class="fixed inset-0 z-50 flex lg:hidden">
            <div class="flex w-72 flex-col bg-[#0F172A] p-5 text-slate-100">
                <div class="flex items-center justify-between border-b border-slate-800 pb-4">
                    <span class="text-sm font-bold text-white">Developer Command</span>
                    <button type="button" class="rounded-full p-1 hover:bg-slate-800" @click="sidebarOpen = false"><X class="h-5 w-5" /></button>
                </div>
                <nav class="mt-4 flex-1 space-y-1.5">
                    <RouterLink
                        v-for="item in navItems"
                        :key="item.to"
                        :to="item.to"
                        class="flex items-center gap-3 rounded-full px-4 py-2.5 text-sm font-semibold"
                        :class="route.path === item.to ? 'bg-white text-[#0F172A]' : 'text-slate-300'"
                        @click="sidebarOpen = false"
                    >
                        <component :is="item.icon" class="h-4 w-4" />
                        <span>{{ t(item.labelKey) }}</span>
                    </RouterLink>
                </nav>
            </div>
            <div class="flex-1 bg-slate-950/60 backdrop-blur-xs" @click="sidebarOpen = false" />
        </div>

        <!-- Full-Width Developer Main Workspace -->
        <div class="flex min-w-0 flex-1 flex-col">
            <header class="sticky top-0 z-30 px-4 pt-3 sm:px-6 lg:px-8">
                <div class="flex items-center justify-between gap-4 rounded-full border border-(--ros-border) bg-white/95 px-4 py-2.5 shadow-sm backdrop-blur-md sm:px-6">
                    <div class="flex items-center gap-3">
                        <button type="button" class="rounded-full border border-(--ros-border) p-2 lg:hidden" @click="sidebarOpen = true">
                            <Menu class="h-4 w-4" />
                        </button>
                        <h1 class="text-sm font-bold text-(--ros-text-primary) sm:text-base">{{ t('dashboard.developer_heading') }}</h1>
                    </div>
                    <div class="flex items-center gap-2.5">
                        <LocaleSwitcher />
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-full border border-(--ros-border) px-3.5 py-1.5 text-xs font-semibold text-(--ros-text-primary) hover:bg-slate-50 lg:hidden"
                            @click="handleLogout"
                        >
                            <LogOut class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </div>
            </header>

            <main class="w-full flex-1 px-4 py-6 sm:px-6 lg:px-8">
                <slot />
            </main>
        </div>
    </div>
</template>
