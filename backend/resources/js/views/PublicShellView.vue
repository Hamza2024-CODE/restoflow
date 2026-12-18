<script setup lang="ts">
import { nextTick, onMounted, onUnmounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { useI18n } from 'vue-i18n';
import gsap from 'gsap';
import {
    ArrowRight,
    BarChart3,
    Check,
    CheckCircle2,
    ChefHat,
    CreditCard,
    Layers,
    Monitor,
    QrCode,
    Receipt,
    ShieldCheck,
    Smartphone,
    Sparkles,
    Users,
    Utensils,
} from 'lucide-vue-next';
import PublicLayout from '@/components/PublicLayout.vue';
import AppDownloadSection from '@/components/AppDownloadSection.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { useScrollEffects } from '@/composables/useScrollEffects';
import { api } from '@/services/api';
import type { LocaleCode, PlanSummary } from '@/types';

const { t, tm, locale } = useI18n();
const plans = ref<PlanSummary[]>([]);
const plansLoading = ref(true);
const billingCycle = ref<'monthly' | 'yearly'>('monthly');
const heroRoot = ref<HTMLElement | null>(null);
const scrollPageRoot = ref<HTMLElement | null>(null);
const activeSlide = ref(0);

const { refresh: refreshScrollEffects } = useScrollEffects(scrollPageRoot);

const heroSlides = [
    '/images/hero-platform-showcase.jpg',
    '/images/signage-tv-preview.jpg',
    '/images/dish-lamb-platter.jpg',
];

const featureIcons = [Layers, QrCode, ChefHat, Receipt, Smartphone, Monitor, BarChart3, ShieldCheck];
const onboardingIcons = [Users, CheckCircle2, Layers, QrCode];

const showcaseGallery = [
    { image: '/images/hero-platform-showcase.jpg', titleKey: 'home.gallery.tablet_title', descKey: 'home.gallery.tablet_desc' },
    { image: '/images/dish-lamb-platter.jpg', titleKey: 'home.gallery.dish_title', descKey: 'home.gallery.dish_desc' },
    { image: '/images/signage-tv-preview.jpg', titleKey: 'home.gallery.signage_title', descKey: 'home.gallery.signage_desc' },
];

let slideTimer: number | null = null;
let ctx: gsap.Context | null = null;

function pickLocalized(map: Record<string, string | undefined> | undefined): string {
    if (!map) return '';
    const loc = locale.value as LocaleCode;
    return map[loc] || map.en || map.fr || map.ar || '';
}

onMounted(async () => {
    try {
        const plansRes = await api.get<{ data: PlanSummary[] }>('/public/plans');
        plans.value = plansRes.data.data;
        await nextTick();
        refreshScrollEffects();
    } catch {
        plans.value = [];
    } finally {
        plansLoading.value = false;
    }

    slideTimer = window.setInterval(() => {
        activeSlide.value = (activeSlide.value + 1) % heroSlides.length;
    }, 5500);

    const reducedMotion = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    if (!reducedMotion && heroRoot.value) {
        ctx = gsap.context(() => {
            gsap.from('.hero-stagger', {
                y: 28,
                opacity: 0,
                duration: 0.85,
                stagger: 0.12,
                ease: 'power3.out',
            });
            gsap.to('.hero-float', {
                y: -10,
                duration: 2.8,
                repeat: -1,
                yoyo: true,
                ease: 'sine.inOut',
            });
        }, heroRoot.value);
    }
});

onUnmounted(() => {
    if (slideTimer) clearInterval(slideTimer);
    ctx?.revert();
});
</script>

<template>
    <PublicLayout>
        <div ref="scrollPageRoot" class="relative w-full overflow-x-clip">
            <!-- Full-Screen Edge-to-Edge Animated Glassmorphic Hero -->
            <section
                ref="heroRoot"
                class="relative flex min-h-dvh w-full items-center overflow-hidden bg-[#0F172A] px-6 pt-28 pb-16 text-white sm:px-10 lg:px-16"
            >
            <!-- Crossfading Full-Bleed Background Media & Ambient Light Orbs -->
            <div class="pointer-events-none absolute inset-0">
                <img
                    v-for="(src, idx) in heroSlides"
                    :key="src"
                    :src="src"
                    alt="Restaurant OS Showcase"
                    class="scroll-parallax absolute inset-0 h-full w-full object-cover transition-all duration-1000 ease-out"
                    :class="activeSlide === idx ? 'scale-105 opacity-45' : 'scale-100 opacity-0'"
                />
                <div class="absolute -top-24 start-1/4 h-96 w-96 rounded-full bg-teal-500/25 blur-3xl" />
                <div class="absolute end-1/6 -bottom-24 h-96 w-96 rounded-full bg-blue-500/25 blur-3xl" />
                <div class="absolute inset-0 bg-gradient-to-t from-[#0F172A] via-[#0F172A]/70 to-[#0F172A]/55" />
            </div>

            <div class="relative z-10 grid w-full gap-12 lg:grid-cols-12 lg:items-center">
                <div class="space-y-6 lg:col-span-7">
                    <span class="hero-stagger ros-glass-dark inline-flex items-center gap-2 rounded-full px-4 py-1.5 text-xs font-semibold text-teal-300">
                        <Sparkles class="h-3.5 w-3.5" />
                        <span>{{ t('home.badge') }}</span>
                    </span>

                    <h1 class="hero-stagger text-4xl font-extrabold leading-[1.15] tracking-tight text-white sm:text-5xl lg:text-6xl xl:text-7xl">
                        {{ t('home.headline') }}
                    </h1>

                    <p class="hero-stagger max-w-2xl text-base leading-relaxed text-slate-200 sm:text-xl">
                        {{ t('home.subheadline') }}
                    </p>

                    <div class="hero-stagger flex flex-wrap gap-3.5 pt-2">
                        <RouterLink
                            to="/register"
                            class="inline-flex items-center gap-2.5 rounded-full bg-teal-600 px-7 py-3.5 text-sm font-bold text-white shadow-lg shadow-teal-950/30 transition hover:bg-teal-500"
                        >
                            <span>{{ t('home.cta_register') }}</span>
                            <ArrowRight class="h-4 w-4 rtl:rotate-180" />
                        </RouterLink>
                        <RouterLink
                            to="/demos"
                            class="inline-flex items-center gap-2.5 rounded-full border border-white/25 bg-white/10 px-7 py-3.5 text-sm font-semibold text-white backdrop-blur-md transition hover:bg-white/20"
                        >
                            <Utensils class="h-4 w-4 text-teal-300" />
                            <span>{{ t('home.cta_demo') }}</span>
                        </RouterLink>
                        <RouterLink
                            to="/downloads"
                            class="inline-flex items-center gap-2 rounded-full border border-white/20 bg-slate-900/60 px-6 py-3.5 text-sm font-semibold text-slate-100 backdrop-blur-md transition hover:border-teal-400/50"
                        >
                            <Smartphone class="h-4 w-4 text-emerald-400" />
                            <span>{{ t('nav.downloads') }}</span>
                        </RouterLink>
                    </div>
                </div>

                <!-- Floating Frosted Glass Showcase Card -->
                <div class="hero-float hidden lg:col-span-5 lg:block">
                    <div class="ros-glass-dark overflow-hidden rounded-3xl p-3.5">
                        <img
                            :src="heroSlides[activeSlide]"
                            alt="RestoFlow Experience"
                            class="aspect-video w-full rounded-2xl object-cover"
                        />
                        <div class="mt-3 grid grid-cols-3 gap-2.5 px-1 pb-1 text-center text-xs">
                            <div class="rounded-2xl border border-white/10 bg-white/10 px-3 py-2.5 backdrop-blur-md">
                                <p class="font-bold text-teal-300">{{ t('home.hero_qr_title') }}</p>
                                <p class="mt-0.5 text-[11px] text-slate-200">{{ t('home.hero_qr_sub') }}</p>
                            </div>
                            <div class="rounded-2xl border border-white/10 bg-white/10 px-3 py-2.5 backdrop-blur-md">
                                <p class="font-bold text-sky-300">{{ t('home.hero_kds_title') }}</p>
                                <p class="mt-0.5 text-[11px] text-slate-200">{{ t('home.hero_kds_sub') }}</p>
                            </div>
                            <div class="rounded-2xl border border-white/10 bg-white/10 px-3 py-2.5 backdrop-blur-md">
                                <p class="font-bold text-emerald-300">{{ t('home.hero_web_title') }}</p>
                                <p class="mt-0.5 text-[11px] text-slate-200">{{ t('home.hero_web_sub') }}</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Full-Width Visual Showcase Strip (Glassmorphism + Scroll Stagger) -->
        <section class="relative w-full bg-gradient-to-br from-slate-50 via-blue-50/40 to-teal-50/40 px-6 py-20 sm:px-10 lg:px-16">
            <div class="scroll-stagger-group grid w-full gap-6 md:grid-cols-3">
                <article
                    v-for="item in showcaseGallery"
                    :key="item.image"
                    class="scroll-stagger-item ros-glass group overflow-hidden rounded-3xl transition duration-300 hover:-translate-y-1.5"
                >
                    <div class="overflow-hidden">
                        <img :src="item.image" :alt="t(item.titleKey)" class="aspect-video w-full object-cover transition duration-500 group-hover:scale-105" />
                    </div>
                    <div class="p-6">
                        <h3 class="text-base font-bold text-(--ros-text-primary)">{{ t(item.titleKey) }}</h3>
                        <p class="mt-1.5 text-sm leading-relaxed text-(--ros-text-secondary)">{{ t(item.descKey) }}</p>
                    </div>
                </article>
            </div>
        </section>

        <!-- Full-Width Hospitality Capabilities (Glassmorphic Cards + Scroll Reveal) -->
        <section class="relative w-full overflow-hidden border-y border-white/60 bg-gradient-to-b from-white via-slate-50/80 to-blue-50/30 px-6 py-20 sm:px-10 lg:px-16">
            <div class="pointer-events-none absolute -top-24 -end-24 h-80 w-80 rounded-full bg-teal-400/15 blur-3xl" />
            <div class="pointer-events-none absolute -bottom-24 -start-24 h-80 w-80 rounded-full bg-blue-400/15 blur-3xl" />

            <div class="scroll-reveal relative z-10 max-w-3xl">
                <h2 class="text-3xl font-bold tracking-tight text-(--ros-text-primary)">{{ t('public.features_title') }}</h2>
                <p class="mt-2 text-base text-(--ros-text-secondary)">{{ t('public.features_subtitle') }}</p>
            </div>
            <div class="scroll-stagger-group relative z-10 mt-10 grid w-full gap-6 sm:grid-cols-2 lg:grid-cols-4">
                <article
                    v-for="(item, idx) in (tm('public.features_items') as Array<{ title: string; desc: string }>)"
                    :key="idx"
                    class="scroll-stagger-item ros-glass rounded-3xl p-6 transition hover:-translate-y-1"
                >
                    <span class="inline-flex h-11 w-11 items-center justify-center rounded-2xl bg-teal-500/15 text-teal-700 backdrop-blur-xs">
                        <component :is="featureIcons[idx % featureIcons.length]" class="h-5 w-5" :stroke-width="1.8" />
                    </span>
                    <h3 class="mt-4 text-base font-bold text-(--ros-text-primary)">{{ item.title }}</h3>
                    <p class="mt-2 text-xs leading-relaxed text-(--ros-text-secondary)">{{ item.desc }}</p>
                </article>
            </div>
        </section>

        <!-- Full-Width Onboarding Journey -->
        <section class="w-full px-6 py-20 sm:px-10 lg:px-16">
            <h2 class="scroll-reveal text-3xl font-bold tracking-tight text-(--ros-text-primary)">{{ t('home.onboarding_title') }}</h2>
            <div class="scroll-stagger-group mt-8 grid w-full gap-6 sm:grid-cols-2 lg:grid-cols-4">
                <div
                    v-for="(step, idx) in (tm('home.onboarding_steps') as Array<{ title: string; desc: string }>)"
                    :key="idx"
                    class="scroll-stagger-item ros-glass rounded-3xl p-6"
                >
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-2xl bg-blue-500/15 text-(--ros-primary)">
                        <component :is="onboardingIcons[idx % onboardingIcons.length]" class="h-5 w-5" />
                    </span>
                    <h3 class="mt-4 text-sm font-bold text-(--ros-text-primary)">{{ step.title }}</h3>
                    <p class="mt-2 text-xs leading-relaxed text-(--ros-text-secondary)">{{ step.desc }}</p>
                </div>
            </div>
        </section>

        <!-- Full-Width Subscription Plans (Glassmorphic Tiers + Scroll Animation) -->
        <section class="relative w-full overflow-hidden bg-gradient-to-tr from-slate-100/80 via-white to-teal-50/50 px-6 py-20 sm:px-10 lg:px-16">
            <div class="scroll-reveal flex flex-wrap items-end justify-between gap-4">
                <div>
                    <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-teal-700">
                        <CreditCard class="h-4 w-4" />
                        <span>{{ t('home.saas_badge') }}</span>
                    </span>
                    <h2 class="mt-1 text-3xl font-bold tracking-tight text-(--ros-text-primary)">{{ t('home.plans_heading') }}</h2>
                </div>
                <div class="ros-glass-pill inline-flex rounded-full p-1">
                    <button
                        type="button"
                        class="rounded-full px-5 py-2 text-xs font-semibold transition"
                        :class="billingCycle === 'monthly' ? 'bg-[#0F172A] text-white' : 'text-(--ros-text-secondary)'"
                        @click="billingCycle = 'monthly'"
                    >
                        {{ t('home.billing_monthly') }}
                    </button>
                    <button
                        type="button"
                        class="rounded-full px-5 py-2 text-xs font-semibold transition"
                        :class="billingCycle === 'yearly' ? 'bg-[#0F172A] text-white' : 'text-(--ros-text-secondary)'"
                        @click="billingCycle = 'yearly'"
                    >
                        {{ t('home.billing_yearly') }}
                    </button>
                </div>
            </div>

            <SkeletonLoader v-if="plansLoading" variant="cards" :columns="4" :count="4" class="mt-8" />

            <div v-else class="scroll-stagger-group mt-8 grid w-full gap-6 sm:grid-cols-2 lg:grid-cols-4">
                <article
                    v-for="plan in plans"
                    :key="plan.id"
                    class="scroll-stagger-item ros-glass flex flex-col justify-between rounded-3xl p-6 transition hover:-translate-y-1"
                    :class="plan.is_featured ? 'ring-2 ring-teal-500/40 bg-white/85' : ''"
                >
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-lg font-bold text-(--ros-text-primary)">{{ pickLocalized(plan.name) }}</h3>
                            <span
                                v-if="plan.is_featured"
                                class="inline-flex items-center gap-1 rounded-full bg-teal-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-teal-700"
                            >
                                <Sparkles class="h-3 w-3" />
                                {{ t('home.popular_badge') }}
                            </span>
                            <span v-else-if="plan.trial_days > 0" class="rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-(--ros-success)">
                                {{ t('home.trial_days', { days: plan.trial_days }) }}
                            </span>
                        </div>
                        <p class="mt-2 text-xs leading-relaxed text-(--ros-text-secondary)">{{ pickLocalized(plan.description) }}</p>
                        <div class="mt-5 flex items-baseline gap-1">
                            <span class="font-mono text-2xl font-extrabold text-(--ros-text-primary)">
                                {{ billingCycle === 'yearly' ? plan.price_yearly_formatted : plan.price_monthly_formatted }}
                            </span>
                            <span class="text-xs text-(--ros-text-secondary)">
                                {{ billingCycle === 'yearly' ? t('home.per_year') : t('home.per_month') }}
                            </span>
                        </div>
                        <ul class="mt-5 space-y-2.5 border-t border-slate-200/70 pt-4 text-xs text-(--ros-text-secondary)">
                            <li class="flex items-center gap-2"><Check class="h-4 w-4 text-(--ros-success)" />{{ t('home.quotas.menus', { count: plan.quotas.max_menus }) }}</li>
                            <li class="flex items-center gap-2"><Check class="h-4 w-4 text-(--ros-success)" />{{ t('home.quotas.products', { count: plan.quotas.max_products }) }}</li>
                            <li class="flex items-center gap-2"><Check class="h-4 w-4 text-(--ros-success)" />{{ t('home.quotas.staff', { count: plan.quotas.max_staff }) }}</li>
                            <li class="flex items-center gap-2"><Check class="h-4 w-4 text-(--ros-success)" />{{ t('home.quotas.tables', { count: plan.quotas.max_tables }) }}</li>
                        </ul>
                    </div>
                    <RouterLink
                        :to="{ path: '/register', query: { plan: plan.code, cycle: billingCycle } }"
                        class="mt-6 block rounded-full px-5 py-3 text-center text-xs font-bold text-white transition"
                        :class="plan.is_featured ? 'bg-teal-600 hover:bg-teal-700' : 'bg-[#0F172A] hover:bg-slate-800'"
                    >
                        {{ t('home.cta_register') }}
                    </RouterLink>
                </article>
            </div>
        </section>

        <!-- Full-Width Mobile Web & App Download Hub -->
        <div class="scroll-reveal w-full px-6 py-20 sm:px-10 lg:px-16">
            <AppDownloadSection />
        </div>
        </div>
    </PublicLayout>
</template>
