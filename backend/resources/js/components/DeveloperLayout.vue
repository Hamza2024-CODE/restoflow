<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import {
    Building2,
    CreditCard,
    LayoutDashboard,
    Maximize2,
    Menu,
    Minimize2,
    ShieldCheck,
} from 'lucide-vue-next';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import PortalSidebar, { type SidebarNavItem } from '@/components/PortalSidebar.vue';
import { useFullscreen } from '@/composables/useFullscreen';
import { useAuthStore } from '@/stores/auth';

const { t } = useI18n();
const router = useRouter();
const auth = useAuthStore();
const sidebarOpen = ref(false);
const { isFullscreen, toggleFullscreen } = useFullscreen();

const navItems = computed<SidebarNavItem[]>(() => [
    {
        id: 'overview',
        to: '/developer',
        icon: LayoutDashboard,
        labelKey: 'dev.nav.overview',
    },
    {
        id: 'tenants',
        icon: Building2,
        labelKey: 'dev.nav.restaurants',
        children: [
            { to: '/developer/restaurants', labelKey: 'dev.nav.restaurants' },
            { to: '/developer/users', labelKey: 'dev.nav.users' },
        ],
    },
    {
        id: 'billing_plane',
        icon: CreditCard,
        labelKey: 'dev.nav.subscriptions',
        children: [
            { to: '/developer/subscriptions', labelKey: 'dev.nav.subscriptions' },
            { to: '/developer/payments', labelKey: 'dev.nav.payments' },
        ],
    },
    {
        id: 'security_support',
        icon: ShieldCheck,
        labelKey: 'dev.nav.audit',
        children: [
            { to: '/developer/support', labelKey: 'dev.nav.support' },
            { to: '/developer/audit', labelKey: 'dev.nav.audit' },
            { to: '/developer/settings', labelKey: 'dev.nav.settings' },
        ],
    },
]);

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
    <div class="flex min-h-screen w-full bg-[#F1F5F9] text-(--ros-text-primary)">
        <PortalSidebar
            :items="navItems"
            :workspace-title="t('brand.name')"
            :workspace-subtitle="t('sidebar.developer_command')"
            :user-name="auth.devUser?.name || t('sidebar.developer_label')"
            :user-email="auth.devUser?.email || ''"
            :brand-icon="ShieldCheck"
            :mobile-open="sidebarOpen"
            home-to="/"
            storage-key="ros_dev_sidebar_collapsed"
            @update:mobile-open="sidebarOpen = $event"
            @logout="handleLogout"
        />

        <!-- Full-Width Developer Main Workspace -->
        <div class="flex min-w-0 flex-1 flex-col">
            <header class="sticky top-0 z-30 px-4 pt-3 sm:px-6 lg:px-8">
                <div class="ros-glass-pill flex items-center justify-between gap-4 rounded-2xl px-4 py-2.5 sm:px-6">
                    <div class="flex items-center gap-3">
                        <button
                            type="button"
                            class="rounded-xl border border-(--ros-border) p-2 lg:hidden"
                            @click="sidebarOpen = true"
                        >
                            <Menu class="h-4 w-4" />
                        </button>
                        <h1 class="text-sm font-bold text-(--ros-text-primary) sm:text-base">
                            {{ t('dashboard.developer_heading') }}
                        </h1>
                    </div>
                    <div class="flex items-center gap-2.5">
                        <button
                            type="button"
                            data-fullscreen-toggle
                            :aria-label="isFullscreen ? t('common.fullscreen_exit') : t('common.fullscreen_enter')"
                            :title="isFullscreen ? t('common.fullscreen_exit') : t('common.fullscreen_enter')"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-(--ros-border) bg-white px-2.5 py-1.5 text-xs font-semibold text-(--ros-text-primary) transition hover:border-(--ros-primary)"
                            @click="toggleFullscreen"
                        >
                            <Minimize2 v-if="isFullscreen" class="h-3.5 w-3.5 text-teal-600" />
                            <Maximize2 v-else class="h-3.5 w-3.5 text-(--ros-primary)" />
                            <span class="hidden md:inline">
                                {{ isFullscreen ? t('common.fullscreen_exit') : t('common.fullscreen_enter') }}
                            </span>
                        </button>
                        <LocaleSwitcher />
                    </div>
                </div>
            </header>

            <main class="w-full flex-1 px-4 py-6 sm:px-6 lg:px-8">
                <slot />
            </main>
        </div>
    </div>
</template>
