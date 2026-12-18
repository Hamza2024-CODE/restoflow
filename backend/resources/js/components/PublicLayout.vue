<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import {
    ChefHat,
    ChevronDown,
    CreditCard,
    Home,
    LogIn,
    PlayCircle,
    Search,
    ShieldCheck,
    Smartphone,
    Sparkles,
    Store,
    Utensils,
    UtensilsCrossed,
} from 'lucide-vue-next';
import BrandLogo from '@/components/BrandLogo.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';

const { t } = useI18n();
const route = useRoute();
const exploreOpen = ref(false);
const scrollProgress = ref(0);
const isScrolled = ref(false);

function handleWindowScroll(): void {
    const scrollTop = window.scrollY || document.documentElement.scrollTop || 0;
    const docHeight = Math.max(1, document.documentElement.scrollHeight - window.innerHeight);
    isScrolled.value = scrollTop > 24;
    scrollProgress.value = Math.min(100, Math.max(0, Math.round((scrollTop / docHeight) * 100)));
}

onMounted(() => {
    window.addEventListener('scroll', handleWindowScroll, { passive: true });
    handleWindowScroll();
});

onUnmounted(() => {
    window.removeEventListener('scroll', handleWindowScroll);
});

const primaryLinks = [
    { to: '/', key: 'nav.home', match: (p: string) => p === '/' },
    { to: '/about', key: 'nav.about', match: (p: string) => p === '/about' },
];

const dropdownLinks = [
    { to: '/features', key: 'nav.features', icon: Sparkles },
    { to: '/demos', key: 'nav.demos', icon: PlayCircle },
    { to: '/pricing', key: 'nav.pricing', icon: CreditCard },
    { to: '/downloads', key: 'nav.downloads', icon: Smartphone },
];

const secondaryLinks = [
    { to: '/pricing', key: 'nav.pricing', match: (p: string) => p === '/pricing' },
    { to: '/contact', key: 'nav.contact', match: (p: string) => p === '/contact' },
];

const isExploreActive = computed(() =>
    ['/features', '/demos', '/downloads'].includes(route.path)
);

const mobileDockItems = [
    { to: '/', labelKey: 'nav.dock_home', icon: Home, activeMatch: (p: string) => p === '/' },
    { to: '/demos', labelKey: 'nav.dock_menus', icon: UtensilsCrossed, activeMatch: (p: string) => p === '/demos' },
    { to: '/features', labelKey: 'nav.dock_features', icon: ChefHat, activeMatch: (p: string) => p === '/features' || p === '/downloads' },
    { to: '/pricing', labelKey: 'nav.dock_plans', icon: CreditCard, activeMatch: (p: string) => p === '/pricing' || p === '/contact' },
    { to: '/login', labelKey: 'nav.dock_portal', icon: Store, activeMatch: (p: string) => p === '/login' || p === '/register', liveDot: true },
];
</script>

<template>
    <div class="flex min-h-screen w-full flex-col bg-(--ros-bg-light) pb-24 text-(--ros-text-primary) lg:pb-0">
        <!-- Live Scroll Progress Track -->
        <div class="pointer-events-none fixed inset-x-0 top-0 z-50 h-0.5 bg-transparent">
            <div
                data-scroll-progress
                class="h-full bg-gradient-to-r from-teal-500 via-(--ros-primary) to-emerald-400 transition-[width] duration-150 ease-out"
                :style="{ width: `${scrollProgress}%` }"
            />
        </div>

        <!-- Floating Glassmorphic Full-Width Pill Top Navbar -->
        <header class="fixed inset-x-0 top-0 z-40 px-3 pt-3 sm:px-6 lg:px-10">
            <div
                class="ros-glass-pill mx-auto flex w-full items-center justify-between gap-3 rounded-full px-3 py-2 transition-all duration-300 sm:px-5"
                :class="isScrolled ? 'shadow-xl shadow-slate-950/10' : ''"
            >
                <RouterLink to="/" class="shrink-0 ps-1" @click="exploreOpen = false">
                    <BrandLogo />
                </RouterLink>

                <!-- Center Pill Links (Desktop) -->
                <nav class="hidden items-center gap-1 lg:flex" aria-label="Main Navigation">
                    <RouterLink
                        v-for="link in primaryLinks"
                        :key="link.to"
                        :to="link.to"
                        class="rounded-full px-4 py-2 text-sm font-semibold transition-all"
                        :class="
                            link.match(route.path)
                                ? 'bg-[#0F172A] text-white shadow-xs'
                                : 'text-(--ros-text-primary) hover:bg-slate-100'
                        "
                    >
                        {{ t(link.key) }}
                    </RouterLink>

                    <!-- Platform Dropdown Pill -->
                    <div class="relative">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-full px-4 py-2 text-sm font-semibold transition-all"
                            :class="
                                isExploreActive || exploreOpen
                                    ? 'bg-[#0F172A] text-white shadow-xs'
                                    : 'text-(--ros-text-primary) hover:bg-slate-100'
                            "
                            @click="exploreOpen = !exploreOpen"
                        >
                            <span>{{ t('nav.explore_menu') }}</span>
                            <ChevronDown class="h-3.5 w-3.5 transition-transform" :class="exploreOpen ? 'rotate-180' : ''" />
                        </button>

                        <div
                            v-if="exploreOpen"
                            class="ros-glass-pill absolute start-0 top-full mt-2 w-60 rounded-3xl p-2 shadow-2xl"
                        >
                            <RouterLink
                                v-for="sub in dropdownLinks"
                                :key="sub.to"
                                :to="sub.to"
                                class="flex items-center gap-2.5 rounded-xl px-3.5 py-2.5 text-sm font-medium text-(--ros-text-primary) transition hover:bg-slate-100"
                                @click="exploreOpen = false"
                            >
                                <component :is="sub.icon" class="h-4 w-4 text-(--ros-primary)" />
                                <span>{{ t(sub.key) }}</span>
                            </RouterLink>
                        </div>
                    </div>

                    <RouterLink
                        v-for="link in secondaryLinks"
                        :key="link.to"
                        :to="link.to"
                        class="rounded-full px-4 py-2 text-sm font-semibold transition-all"
                        :class="
                            link.match(route.path)
                                ? 'bg-[#0F172A] text-white shadow-xs'
                                : 'text-(--ros-text-primary) hover:bg-slate-100'
                        "
                    >
                        {{ t(link.key) }}
                    </RouterLink>
                </nav>

                <!-- Right Pill Controls -->
                <div class="flex items-center gap-2">
                    <RouterLink
                        to="/demos"
                        class="hidden h-10 w-10 items-center justify-center rounded-full border border-(--ros-border) bg-white text-(--ros-text-primary) transition hover:border-(--ros-primary) hover:text-(--ros-primary) sm:inline-flex"
                        :title="t('nav.demos')"
                    >
                        <Search class="h-4 w-4" :stroke-width="2" />
                    </RouterLink>

                    <LocaleSwitcher />

                    <RouterLink
                        to="/login"
                        class="hidden items-center gap-1.5 rounded-full border border-(--ros-border) bg-white px-4 py-2 text-xs font-semibold text-(--ros-text-primary) transition hover:bg-slate-50 md:inline-flex"
                    >
                        <LogIn class="h-3.5 w-3.5 text-(--ros-text-secondary)" />
                        <span>{{ t('nav.restaurant_login') }}</span>
                    </RouterLink>

                    <RouterLink
                        to="/register"
                        class="hidden items-center gap-1.5 rounded-full bg-teal-600 px-5 py-2.5 text-xs font-semibold text-white shadow-sm transition hover:bg-teal-700 sm:inline-flex"
                    >
                        <Utensils class="h-3.5 w-3.5" />
                        <span>{{ t('nav.register') }}</span>
                    </RouterLink>

                    <RouterLink
                        to="/developer/login"
                        class="hidden h-10 w-10 items-center justify-center rounded-full bg-[#0F172A] text-white transition hover:bg-slate-800 xl:inline-flex"
                        :title="t('nav.developer_portal')"
                    >
                        <ShieldCheck class="h-4 w-4 text-emerald-400" :stroke-width="1.9" />
                    </RouterLink>
                </div>
            </div>
        </header>

        <!-- Full-Width Content Canvas -->
        <main class="w-full flex-1" @click="exploreOpen = false">
            <slot />
        </main>

        <!-- Mobile Bottom Floating Glass Pill Dock -->
        <nav
            class="ros-glass-pill fixed inset-x-0 bottom-3 z-50 mx-auto flex w-[94%] max-w-md items-center justify-between gap-1 rounded-full px-2 py-1.5 shadow-2xl shadow-slate-950/20 lg:hidden"
            aria-label="Mobile Bottom Navigation"
        >
            <RouterLink
                v-for="item in mobileDockItems"
                :key="item.to"
                :to="item.to"
                class="relative flex flex-1 flex-col items-center justify-center gap-0.5 rounded-full px-2 py-1.5 transition-all"
                :class="
                    item.activeMatch(route.path)
                        ? 'bg-[#0F172A] text-white shadow-xs'
                        : 'text-slate-600 hover:bg-slate-100 hover:text-[#0F172A]'
                "
                :aria-label="t(item.labelKey)"
            >
                <span class="relative">
                    <component
                        :is="item.icon"
                        class="h-4 w-4 sm:h-5 sm:w-5"
                        :stroke-width="item.activeMatch(route.path) ? 2.2 : 1.85"
                    />
                    <span
                        v-if="item.liveDot"
                        class="absolute -end-1 -top-0.5 h-2 w-2 rounded-full border border-white bg-emerald-500"
                    />
                </span>
                <span class="truncate text-[10px] font-semibold leading-tight">
                    {{ t(item.labelKey) }}
                </span>
            </RouterLink>
        </nav>

        <!-- Edge-to-Edge Full-Width Footer -->
        <footer class="w-full border-t border-(--ros-border) bg-white px-6 py-10 sm:px-10 lg:px-16">
            <div class="flex w-full flex-col items-start justify-between gap-6 text-xs text-(--ros-text-secondary) sm:flex-row sm:items-center">
                <div>
                    <p class="text-sm font-bold text-(--ros-text-primary)">Restaurant OS — RestoFlow</p>
                    <p class="mt-1">{{ t('brand.tagline') }}</p>
                    <p class="mt-1 font-mono text-[11px] text-(--ros-text-primary)">
                        Built by <strong>Hamza Boubakar Seddik</strong> · Algeria · 2026
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-5 font-medium">
                    <RouterLink to="/features" class="hover:text-(--ros-text-primary)">{{ t('nav.features') }}</RouterLink>
                    <RouterLink to="/pricing" class="hover:text-(--ros-text-primary)">{{ t('nav.pricing') }}</RouterLink>
                    <RouterLink to="/downloads" class="hover:text-(--ros-text-primary)">{{ t('nav.downloads') }}</RouterLink>
                    <RouterLink to="/demos" class="hover:text-(--ros-text-primary)">{{ t('nav.demos') }}</RouterLink>
                    <RouterLink to="/about" class="hover:text-(--ros-text-primary)">{{ t('nav.about') }}</RouterLink>
                    <RouterLink to="/contact" class="hover:text-(--ros-text-primary)">{{ t('nav.contact') }}</RouterLink>
                    <RouterLink to="/developer/login" class="font-semibold text-(--ros-text-primary) hover:text-(--ros-primary)">{{ t('nav.developer_portal') }}</RouterLink>
                    <RouterLink to="/terms" class="hover:text-(--ros-text-primary)">{{ t('nav.terms') }}</RouterLink>
                    <RouterLink to="/privacy" class="hover:text-(--ros-text-primary)">{{ t('nav.privacy') }}</RouterLink>
                </div>
            </div>
        </footer>
    </div>
</template>
