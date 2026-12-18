<script setup lang="ts">
import { ref } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { Menu, ShieldCheck, X } from 'lucide-vue-next';
import BrandLogo from '@/components/BrandLogo.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';

const { t } = useI18n();
const route = useRoute();
const mobileMenuOpen = ref(false);

const navLinks = [
    { to: '/', key: 'nav.home' },
    { to: '/features', key: 'nav.features' },
    { to: '/demos', key: 'nav.demos' },
    { to: '/pricing', key: 'nav.pricing' },
    { to: '/downloads', key: 'nav.downloads' },
    { to: '/about', key: 'nav.about' },
    { to: '/contact', key: 'nav.contact' },
];
</script>

<template>
    <div class="flex min-h-screen flex-col bg-(--ros-bg-light) text-(--ros-text-primary)">
        <header class="sticky top-0 z-30 border-b border-(--ros-border) bg-(--ros-surface-light)/95 backdrop-blur-xs">
            <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3.5 sm:px-6 lg:px-8">
                <RouterLink to="/" @click="mobileMenuOpen = false">
                    <BrandLogo />
                </RouterLink>

                <nav class="hidden items-center gap-1 lg:flex">
                    <RouterLink
                        v-for="link in navLinks"
                        :key="link.to"
                        :to="link.to"
                        class="rounded-lg px-3 py-2 text-sm font-medium transition-colors"
                        :class="route.path === link.to ? 'bg-blue-50 text-(--ros-primary)' : 'text-(--ros-text-secondary) hover:bg-slate-100 hover:text-(--ros-text-primary)'"
                    >
                        {{ t(link.key) }}
                    </RouterLink>
                </nav>

                <div class="hidden items-center gap-2.5 lg:flex">
                    <LocaleSwitcher />
                    <RouterLink
                        to="/login"
                        class="rounded-lg border border-(--ros-border) bg-white px-3.5 py-2 text-sm font-semibold text-(--ros-text-primary) transition hover:bg-slate-50"
                    >
                        {{ t('nav.restaurant_login') }}
                    </RouterLink>
                    <RouterLink
                        to="/register"
                        class="rounded-lg bg-(--ros-primary) px-3.5 py-2 text-sm font-semibold text-white transition hover:bg-(--ros-primary-hover)"
                    >
                        {{ t('nav.register') }}
                    </RouterLink>
                    <RouterLink
                        to="/developer/login"
                        class="inline-flex items-center gap-1.5 rounded-lg bg-(--ros-bg-dark) px-3 py-2 text-sm font-semibold text-white transition hover:bg-slate-800"
                    >
                        <ShieldCheck class="h-4 w-4 text-(--ros-primary)" :stroke-width="1.8" />
                        <span>{{ t('nav.developer_portal') }}</span>
                    </RouterLink>
                </div>

                <div class="flex items-center gap-2 lg:hidden">
                    <LocaleSwitcher />
                    <button
                        type="button"
                        class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-(--ros-border) bg-white text-(--ros-text-primary)"
                        aria-label="Toggle navigation"
                        @click="mobileMenuOpen = !mobileMenuOpen"
                    >
                        <X v-if="mobileMenuOpen" class="h-5 w-5" />
                        <Menu v-else class="h-5 w-5" />
                    </button>
                </div>
            </div>

            <div v-if="mobileMenuOpen" class="border-t border-(--ros-border) bg-white px-4 py-4 lg:hidden">
                <div class="flex flex-col gap-1.5">
                    <RouterLink
                        v-for="link in navLinks"
                        :key="link.to"
                        :to="link.to"
                        class="rounded-lg px-3 py-2.5 text-sm font-medium"
                        :class="route.path === link.to ? 'bg-blue-50 text-(--ros-primary)' : 'text-(--ros-text-primary)'"
                        @click="mobileMenuOpen = false"
                    >
                        {{ t(link.key) }}
                    </RouterLink>
                </div>
                <div class="mt-4 grid gap-2 border-t border-(--ros-border) pt-4 sm:grid-cols-3">
                    <RouterLink to="/login" class="rounded-lg border border-(--ros-border) px-3 py-2.5 text-center text-sm font-semibold" @click="mobileMenuOpen = false">
                        {{ t('nav.restaurant_login') }}
                    </RouterLink>
                    <RouterLink to="/register" class="rounded-lg bg-(--ros-primary) px-3 py-2.5 text-center text-sm font-semibold text-white" @click="mobileMenuOpen = false">
                        {{ t('nav.register') }}
                    </RouterLink>
                    <RouterLink to="/developer/login" class="rounded-lg bg-(--ros-bg-dark) px-3 py-2.5 text-center text-sm font-semibold text-white" @click="mobileMenuOpen = false">
                        {{ t('nav.developer_portal') }}
                    </RouterLink>
                </div>
            </div>
        </header>

        <main class="flex-1">
            <slot />
        </main>

        <footer class="border-t border-(--ros-border) bg-white">
            <div class="mx-auto flex max-w-7xl flex-col items-start justify-between gap-4 px-4 py-8 text-xs text-(--ros-text-secondary) sm:flex-row sm:items-center sm:px-6 lg:px-8">
                <div>
                    <p class="font-semibold text-(--ros-text-primary)">Restaurant OS — RestoFlow</p>
                    <p class="mt-1">{{ t('brand.tagline') }}</p>
                    <p class="mt-1 font-mono text-[11px] text-(--ros-text-primary)">
                        Built by <strong>Hamza Boubakar Seddik</strong> · Algeria · 2026
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-4">
                    <RouterLink to="/features" class="hover:text-(--ros-text-primary)">{{ t('nav.features') }}</RouterLink>
                    <RouterLink to="/pricing" class="hover:text-(--ros-text-primary)">{{ t('nav.pricing') }}</RouterLink>
                    <RouterLink to="/downloads" class="hover:text-(--ros-text-primary)">{{ t('nav.downloads') }}</RouterLink>
                    <RouterLink to="/demos" class="hover:text-(--ros-text-primary)">{{ t('nav.demos') }}</RouterLink>
                    <RouterLink to="/about" class="hover:text-(--ros-text-primary)">{{ t('nav.about') }}</RouterLink>
                    <RouterLink to="/contact" class="hover:text-(--ros-text-primary)">{{ t('nav.contact') }}</RouterLink>
                    <RouterLink to="/terms" class="hover:text-(--ros-text-primary)">{{ t('nav.terms') }}</RouterLink>
                    <RouterLink to="/privacy" class="hover:text-(--ros-text-primary)">{{ t('nav.privacy') }}</RouterLink>
                </div>
            </div>
        </footer>
    </div>
</template>
