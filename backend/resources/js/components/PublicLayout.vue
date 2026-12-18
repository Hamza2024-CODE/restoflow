<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import {
    ArrowUpRight,
    ChefHat,
    ChevronDown,
    CreditCard,
    FolderGit2,
    Globe,
    Home,
    LogIn,
    Mail,
    Maximize2,
    Minimize2,
    PlayCircle,
    Search,
    ShieldCheck,
    Smartphone,
    Sparkles,
    Store,
    UserCheck,
    Utensils,
    UtensilsCrossed,
} from 'lucide-vue-next';
import BrandLogo from '@/components/BrandLogo.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import { useFullscreen } from '@/composables/useFullscreen';

const { t } = useI18n();
const { isFullscreen, toggleFullscreen } = useFullscreen();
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
    { to: '/creator', key: 'nav.creator_page', icon: UserCheck },
];

const secondaryLinks = [
    { to: '/pricing', key: 'nav.pricing', match: (p: string) => p === '/pricing' },
    { to: '/contact', key: 'nav.contact', match: (p: string) => p === '/contact' },
];

const isExploreActive = computed(() =>
    ['/features', '/demos', '/downloads', '/creator'].includes(route.path)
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
    <div class="flex min-h-screen w-full flex-col bg-(--ros-bg-light) text-(--ros-text-primary)">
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

                    <button
                        type="button"
                        data-fullscreen-toggle
                        :aria-label="isFullscreen ? t('common.fullscreen_exit') : t('common.fullscreen_enter')"
                        :title="isFullscreen ? t('common.fullscreen_exit') : t('common.fullscreen_enter')"
                        class="hidden h-10 w-10 items-center justify-center rounded-full border border-(--ros-border) bg-white text-(--ros-text-primary) transition hover:border-(--ros-primary) hover:text-(--ros-primary) sm:inline-flex"
                        @click="toggleFullscreen"
                    >
                        <Minimize2 v-if="isFullscreen" class="h-4 w-4" :stroke-width="2" />
                        <Maximize2 v-else class="h-4 w-4" :stroke-width="2" />
                    </button>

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

        <!-- Enterprise Glassmorphic Full-Width Footer -->
        <footer
            data-site-footer
            class="relative w-full overflow-hidden border-t border-white/10 bg-[#050811] px-6 pt-16 pb-28 text-slate-300 sm:px-10 lg:px-16 lg:pb-12"
        >
            <div
                class="pointer-events-none absolute inset-0 bg-[linear-gradient(to_right,rgba(255,255,255,0.025)_1px,transparent_1px),linear-gradient(to_bottom,rgba(255,255,255,0.025)_1px,transparent_1px)] bg-[size:48px_48px]"
            />
            <div class="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-teal-400/60 to-transparent" />
            <div class="pointer-events-none absolute -top-28 start-1/4 h-80 w-80 rounded-full bg-teal-500/15 blur-3xl" />
            <div class="pointer-events-none absolute -bottom-24 end-1/4 h-80 w-80 rounded-full bg-blue-600/15 blur-3xl" />

            <div class="relative z-10 w-full space-y-14">
                <!-- Elevated Frosted Glass Top Call-To-Action Strip -->
                <div class="rounded-[2rem] bg-gradient-to-r from-teal-500/25 via-white/10 to-blue-500/25 p-[1px] shadow-2xl shadow-slate-950/60">
                    <div class="ros-glass-dark flex flex-wrap items-center justify-between gap-6 rounded-[calc(2rem-1px)] bg-[#090F1E]/90 p-6 sm:p-8 lg:px-10">
                        <div class="max-w-xl">
                            <span class="inline-flex items-center gap-2 rounded-full border border-emerald-400/30 bg-emerald-500/10 px-3.5 py-1 text-[11px] font-semibold text-emerald-300">
                                <span class="h-1.5 w-1.5 rounded-full bg-emerald-400" />
                                <span>{{ t('footer.status_label') }}</span>
                            </span>
                            <h3 class="mt-3 text-xl font-extrabold tracking-tight text-white sm:text-2xl">
                                {{ t('footer.cta_title') }}
                            </h3>
                        </div>
                        <div class="flex flex-wrap items-center gap-3">
                            <RouterLink
                                to="/register"
                                class="inline-flex items-center gap-2 rounded-full bg-teal-600 px-6 py-3 text-xs font-bold text-white shadow-lg shadow-teal-600/25 transition hover:bg-teal-500"
                            >
                                <Utensils class="h-4 w-4" />
                                <span>{{ t('nav.register') }}</span>
                            </RouterLink>
                            <RouterLink
                                to="/demos"
                                class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/[0.06] px-5 py-3 text-xs font-semibold text-white transition hover:bg-white/[0.14]"
                            >
                                <PlayCircle class="h-4 w-4 text-teal-300" />
                                <span>{{ t('nav.demos') }}</span>
                            </RouterLink>
                            <RouterLink
                                to="/login"
                                class="inline-flex items-center gap-2 rounded-full border border-white/15 bg-white/[0.04] px-5 py-3 text-xs font-semibold text-slate-200 transition hover:bg-white/[0.12] hover:text-white"
                            >
                                <LogIn class="h-3.5 w-3.5 text-sky-300" />
                                <span>{{ t('nav.restaurant_login') }}</span>
                            </RouterLink>
                        </div>
                    </div>
                </div>

                <!-- Structured 4-Column Enterprise Sitemap -->
                <div class="grid gap-10 sm:grid-cols-2 lg:grid-cols-12">
                    <div class="space-y-5 lg:col-span-4">
                        <RouterLink to="/" class="inline-flex items-center gap-3.5">
                            <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br from-teal-500 to-blue-600 text-white shadow-lg shadow-teal-600/25">
                                <UtensilsCrossed class="h-5 w-5" :stroke-width="1.8" />
                            </span>
                            <div>
                                <span class="block text-base font-extrabold tracking-tight text-white">Restaurant OS — RestoFlow</span>
                                <span class="block text-xs text-slate-400">{{ t('brand.tagline') }}</span>
                            </div>
                        </RouterLink>
                        <p class="max-w-sm text-xs leading-relaxed text-slate-400">
                            {{ t('public.about_subtitle') }}
                        </p>
                        <div class="pt-1">
                            <button
                        type="button"
                        data-fullscreen-toggle
                        :aria-label="isFullscreen ? t('common.fullscreen_exit') : t('common.fullscreen_enter')"
                        :title="isFullscreen ? t('common.fullscreen_exit') : t('common.fullscreen_enter')"
                        class="hidden h-10 w-10 items-center justify-center rounded-full border border-(--ros-border) bg-white text-(--ros-text-primary) transition hover:border-(--ros-primary) hover:text-(--ros-primary) sm:inline-flex"
                        @click="toggleFullscreen"
                    >
                        <Minimize2 v-if="isFullscreen" class="h-4 w-4" :stroke-width="2" />
                        <Maximize2 v-else class="h-4 w-4" :stroke-width="2" />
                    </button>

                    <LocaleSwitcher />
                        </div>
                    </div>

                    <div class="lg:col-span-2">
                        <h4 class="text-xs font-bold tracking-wider text-white uppercase">{{ t('footer.col_platform') }}</h4>
                        <ul class="mt-4 space-y-3 text-xs">
                            <li><RouterLink to="/" class="transition hover:text-teal-300">{{ t('nav.home') }}</RouterLink></li>
                            <li><RouterLink to="/features" class="transition hover:text-teal-300">{{ t('nav.features') }}</RouterLink></li>
                            <li><RouterLink to="/demos" class="transition hover:text-teal-300">{{ t('nav.demos') }}</RouterLink></li>
                            <li><RouterLink to="/pricing" class="transition hover:text-teal-300">{{ t('nav.pricing') }}</RouterLink></li>
                        </ul>
                    </div>

                    <div class="lg:col-span-3">
                        <h4 class="text-xs font-bold tracking-wider text-white uppercase">{{ t('footer.col_portal') }}</h4>
                        <ul class="mt-4 space-y-3 text-xs">
                            <li><RouterLink to="/downloads" class="transition hover:text-teal-300">{{ t('nav.downloads') }}</RouterLink></li>
                            <li><RouterLink to="/about" class="transition hover:text-teal-300">{{ t('nav.about') }}</RouterLink></li>
                            <li><RouterLink to="/contact" class="transition hover:text-teal-300">{{ t('nav.contact') }}</RouterLink></li>
                            <li><RouterLink to="/login" class="transition hover:text-teal-300">{{ t('nav.restaurant_login') }}</RouterLink></li>
                        </ul>
                    </div>

                    <div class="space-y-4 lg:col-span-3">
                        <h4 class="text-xs font-bold tracking-wider text-white uppercase">{{ t('footer.col_legal') }}</h4>
                        <RouterLink
                            to="/creator"
                            class="group flex items-center justify-between gap-3 rounded-2xl border border-teal-400/25 bg-white/[0.04] px-4 py-3 text-xs transition hover:border-teal-400/50 hover:bg-white/[0.08]"
                        >
                            <span class="flex items-center gap-2.5">
                                <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-teal-500/20 text-teal-300">
                                    <UserCheck class="h-4 w-4" />
                                </span>
                                <span>
                                    <span class="block font-bold text-white">{{ t('nav.creator_page') }}</span>
                                    <span class="block font-mono text-[10px] text-slate-400">Hamza Boubakar Seddik</span>
                                </span>
                            </span>
                            <ArrowUpRight class="h-4 w-4 text-slate-400 transition group-hover:text-teal-300 rtl:-scale-x-100" />
                        </RouterLink>
                        <ul class="space-y-2.5 text-xs">
                            <li>
                                <RouterLink
                                    to="/developer/login"
                                    class="inline-flex items-center gap-1.5 font-semibold text-emerald-300 transition hover:text-emerald-200"
                                >
                                    <ShieldCheck class="h-3.5 w-3.5" />
                                    <span>{{ t('nav.developer_portal') }}</span>
                                </RouterLink>
                            </li>
                            <li><RouterLink to="/terms" class="transition hover:text-teal-300">{{ t('nav.terms') }}</RouterLink></li>
                            <li><RouterLink to="/privacy" class="transition hover:text-teal-300">{{ t('nav.privacy') }}</RouterLink></li>
                        </ul>
                    </div>
                </div>

                <!-- Bottom Signature & Verified Channels Strip -->
                <div class="flex flex-col items-start justify-between gap-4 border-t border-white/10 pt-6 text-xs text-slate-400 sm:flex-row sm:items-center">
                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1">
                        <p>{{ t('footer.rights') }}</p>
                        <span class="hidden text-slate-700 sm:inline">•</span>
                        <RouterLink to="/creator" class="font-mono text-[11px] text-slate-300 transition hover:text-teal-300">
                            Hamza Boubakar Seddik · Algeria · 2026
                        </RouterLink>
                    </div>

                    <div class="flex items-center gap-2">
                        <a
                            href="mailto:boubakarseddikh@gmail.com"
                            aria-label="Email Hamza Boubakar Seddik"
                            class="flex h-9 w-9 items-center justify-center rounded-full border border-white/10 bg-white/[0.04] text-slate-300 transition hover:border-rose-400/40 hover:bg-rose-500/15 hover:text-white"
                        >
                            <Mail class="h-4 w-4" />
                        </a>
                        <a
                            href="https://www.linkedin.com/in/hamza-boubakare-seddike"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="LinkedIn Hamza Boubakar Seddik"
                            class="flex h-9 w-9 items-center justify-center rounded-full border border-white/10 bg-white/[0.04] text-slate-300 transition hover:border-sky-400/40 hover:bg-sky-500/15 hover:text-white"
                        >
                            <svg class="h-4 w-4 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M19 3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h14m-.5 15.5v-5.3a3.26 3.26 0 0 0-3.26-3.26c-.85 0-1.84.52-2.28 1.3v-1.11h-2.79v8.37h2.79v-4.93c0-.77.62-1.4 1.39-1.4a1.4 1.4 0 0 1 1.4 1.4v4.93h2.75M6.88 8.56a1.68 1.68 0 0 0 1.68-1.68c0-.93-.75-1.69-1.68-1.69a1.69 1.69 0 0 0-1.69 1.69c0 .93.76 1.68 1.69 1.68m1.39 9.94v-8.37H5.5v8.37h2.77z" />
                            </svg>
                        </a>
                        <a
                            href="https://github.com/Hamza2024-CODE/hamza-Portfolio"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="Portfolio Hamza Boubakar Seddik"
                            class="flex h-9 w-9 items-center justify-center rounded-full border border-white/10 bg-white/[0.04] text-slate-300 transition hover:border-teal-400/40 hover:bg-teal-500/15 hover:text-white"
                        >
                            <FolderGit2 class="h-4 w-4" />
                        </a>
                        <a
                            href="https://hamza-boubakare-seddike.gt.tc/?i=1"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="Website Hamza Boubakar Seddik"
                            class="flex h-9 w-9 items-center justify-center rounded-full border border-white/10 bg-white/[0.04] text-slate-300 transition hover:border-emerald-400/40 hover:bg-emerald-500/15 hover:text-white"
                        >
                            <Globe class="h-4 w-4" />
                        </a>
                    </div>
                </div>
            </div>
        </footer>
    </div>
</template>
