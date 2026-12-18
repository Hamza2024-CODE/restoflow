<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { useI18n } from 'vue-i18n';
import {
    ArrowRight,
    Check,
    CheckCircle2,
    ChefHat,
    CreditCard,
    Layers,
    Lock,
    Monitor,
    QrCode,
    Receipt,
    Server,
    Smartphone,
    Sparkles,
    Users,
    Utensils,
} from 'lucide-vue-next';
import PublicLayout from '@/components/PublicLayout.vue';
import AppDownloadSection from '@/components/AppDownloadSection.vue';
import DeveloperProfileCard from '@/components/DeveloperProfileCard.vue';
import { api } from '@/services/api';
import type { HealthResponse, LocaleCode, PlanSummary } from '@/types';

const { t, tm, locale } = useI18n();
const health = ref<HealthResponse | null>(null);
const plans = ref<PlanSummary[]>([]);
const billingCycle = ref<'monthly' | 'yearly'>('monthly');
const loading = ref(true);

const capabilities = [
    { icon: Layers, title: 'MENU STUDIO', desc: 'Visual drag-and-drop builder with validated JSON themes, drafts, and version rollback.' },
    { icon: QrCode, title: 'Dynamic QR Ordering', desc: 'Table, takeaway, and campaign tokens with scan analytics and zero-login customer flow.' },
    { icon: ChefHat, title: 'Kitchen Display System', desc: 'Dark-first touch & 4K KDS boards with priority timers and verified transitions.' },
    { icon: Receipt, title: 'Immutable Invoicing', desc: 'Thermal 58/80mm, A4, and PDF snapshots in Arabic RTL, French, and English.' },
    { icon: Smartphone, title: 'Android APK & iOS PWA', desc: 'Dedicated Manager & Kitchen apps plus instant home-screen install support.' },
    { icon: Monitor, title: '4K Digital Signage', desc: '16:9 landscape menu boards and automated promotional slide rotation.' },
];

const showcaseGallery = [
    {
        image: '/images/hero-platform-showcase.jpg',
        titleKey: 'home.gallery.tablet_title',
        descKey: 'home.gallery.tablet_desc',
    },
    {
        image: '/images/dish-lamb-platter.jpg',
        titleKey: 'home.gallery.dish_title',
        descKey: 'home.gallery.dish_desc',
    },
    {
        image: '/images/signage-tv-preview.jpg',
        titleKey: 'home.gallery.signage_title',
        descKey: 'home.gallery.signage_desc',
    },
];

const onboardingIcons = [Users, CheckCircle2, Layers, QrCode];

function pickLocalized(map: Record<string, string | undefined> | undefined): string {
    if (!map) return '';
    const loc = locale.value as LocaleCode;
    return map[loc] || map.en || map.fr || map.ar || '';
}

onMounted(async () => {
    try {
        const [healthRes, plansRes] = await Promise.all([
            api.get<HealthResponse>('/health'),
            api.get<{ data: PlanSummary[] }>('/public/plans'),
        ]);
        health.value = healthRes.data;
        plans.value = plansRes.data.data;
    } finally {
        loading.value = false;
    }
});
</script>

<template>
    <PublicLayout>
        <!-- Hero Section -->
        <section class="mx-auto max-w-7xl px-4 py-10 sm:px-6 lg:px-8 lg:py-16">
            <div class="grid gap-10 lg:grid-cols-12 lg:items-center">
                <div class="lg:col-span-6">
                    <span class="inline-flex items-center gap-2 rounded-full border border-blue-200 bg-blue-50 px-3 py-1 text-xs font-semibold text-(--ros-primary)">
                        <Layers class="h-3.5 w-3.5" />
                        <span>{{ t('home.badge') }}</span>
                    </span>
                    <h1 class="mt-4 text-3xl font-bold tracking-tight text-(--ros-text-primary) sm:text-4xl lg:text-5xl">
                        {{ t('home.headline') }}
                    </h1>
                    <p class="mt-4 max-w-2xl text-base leading-relaxed text-(--ros-text-secondary) sm:text-lg">
                        {{ t('home.subheadline') }}
                    </p>
                    <div class="mt-8 flex flex-wrap gap-3">
                        <RouterLink
                            to="/register"
                            class="inline-flex items-center gap-2 rounded-xl bg-(--ros-primary) px-5 py-3 text-sm font-semibold text-white transition hover:bg-(--ros-primary-hover)"
                        >
                            <span>{{ t('home.cta_register') }}</span>
                            <ArrowRight class="h-4 w-4 rtl:rotate-180" />
                        </RouterLink>
                        <RouterLink
                            to="/demos"
                            class="inline-flex items-center gap-2 rounded-xl border border-(--ros-border) bg-white px-5 py-3 text-sm font-semibold text-(--ros-text-primary) transition hover:bg-slate-50"
                        >
                            <Utensils class="h-4 w-4 text-(--ros-primary)" />
                            <span>{{ t('home.cta_demo') }}</span>
                        </RouterLink>
                        <RouterLink
                            to="/downloads"
                            class="inline-flex items-center gap-2 rounded-xl border border-(--ros-border) bg-white px-5 py-3 text-sm font-semibold text-(--ros-text-secondary) transition hover:text-(--ros-text-primary)"
                        >
                            <Smartphone class="h-4 w-4 text-(--ros-success)" />
                            <span>{{ t('nav.downloads') }}</span>
                        </RouterLink>
                    </div>
                </div>

                <div class="space-y-4 lg:col-span-6">
                    <div class="overflow-hidden rounded-3xl border border-(--ros-border) bg-slate-900 shadow-md">
                        <img
                            src="/images/hero-platform-showcase.jpg"
                            alt="Restaurant OS Digital Menu and KDS Showcase"
                            class="aspect-video w-full object-cover"
                        />
                    </div>
                    <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                        <div class="flex items-center justify-between border-b border-(--ros-border) pb-3">
                            <div class="flex items-center gap-2.5">
                                <Server class="h-5 w-5 text-(--ros-primary)" />
                                <h2 class="text-sm font-semibold text-(--ros-text-primary)">{{ t('home.system_status') }}</h2>
                            </div>
                            <span
                                class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold"
                                :class="health?.status === 'ok' ? 'bg-emerald-50 text-(--ros-success)' : 'bg-slate-100 text-(--ros-text-secondary)'"
                            >
                                <CheckCircle2 class="h-3.5 w-3.5" />
                                {{ health?.status ?? (loading ? '...' : 'offline') }}
                            </span>
                        </div>
                        <dl class="mt-3 grid gap-2 text-sm sm:grid-cols-3">
                            <div>
                                <dt class="text-xs text-(--ros-text-secondary)">API Version</dt>
                                <dd class="font-mono text-xs font-semibold text-(--ros-text-primary)">{{ health?.api_version ?? 'v1' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-(--ros-text-secondary)">KDS Transport</dt>
                                <dd class="font-mono text-xs font-semibold text-(--ros-text-primary)">{{ health?.realtime_driver ?? 'polling' }}</dd>
                            </div>
                            <div>
                                <dt class="text-xs text-(--ros-text-secondary)">Security</dt>
                                <dd class="inline-flex items-center gap-1 text-xs font-medium text-(--ros-text-primary)">
                                    <Lock class="h-3.5 w-3.5 text-(--ros-success)" />
                                    <span>Sanctum + MFA</span>
                                </dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </div>
        </section>

        <!-- Visual Showcase Gallery -->
        <section class="mx-auto max-w-7xl px-4 pb-12 sm:px-6 lg:px-8">
            <div class="grid gap-6 md:grid-cols-3">
                <article
                    v-for="item in showcaseGallery"
                    :key="item.image"
                    class="overflow-hidden rounded-2xl border border-(--ros-border) bg-white"
                >
                    <img :src="item.image" :alt="t(item.titleKey)" class="aspect-video w-full object-cover" />
                    <div class="p-4">
                        <h3 class="text-sm font-bold text-(--ros-text-primary)">{{ t(item.titleKey) }}</h3>
                        <p class="mt-1 text-xs leading-relaxed text-(--ros-text-secondary)">{{ t(item.descKey) }}</p>
                    </div>
                </article>
            </div>
        </section>

        <!-- Core Capabilities -->
        <section class="border-y border-(--ros-border) bg-white py-12">
            <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
                <h2 class="text-2xl font-bold tracking-tight text-(--ros-text-primary)">{{ t('public.features_title') }}</h2>
                <p class="mt-1 text-sm text-(--ros-text-secondary)">{{ t('public.features_subtitle') }}</p>
                <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                    <article
                        v-for="item in capabilities"
                        :key="item.title"
                        class="rounded-2xl border border-(--ros-border) bg-(--ros-bg-light) p-5 transition hover:border-(--ros-primary)/40"
                    >
                        <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-(--ros-primary)">
                            <component :is="item.icon" class="h-5 w-5" :stroke-width="1.8" />
                        </span>
                        <h3 class="mt-4 text-base font-bold text-(--ros-text-primary)">{{ item.title }}</h3>
                        <p class="mt-1.5 text-xs leading-relaxed text-(--ros-text-secondary)">{{ item.desc }}</p>
                    </article>
                </div>
            </div>
        </section>

        <!-- Onboarding Steps -->
        <section class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
            <h2 class="text-2xl font-bold tracking-tight text-(--ros-text-primary)">{{ t('home.onboarding_title') }}</h2>
            <div class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div
                    v-for="(step, idx) in (tm('home.onboarding_steps') as Array<{ title: string; desc: string }>)"
                    :key="idx"
                    class="rounded-2xl border border-(--ros-border) bg-white p-5"
                >
                    <span class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-blue-50 text-(--ros-primary)">
                        <component :is="onboardingIcons[idx % onboardingIcons.length]" class="h-4 w-4" />
                    </span>
                    <h3 class="mt-3 text-sm font-bold text-(--ros-primary)">{{ step.title }}</h3>
                    <p class="mt-2 text-xs leading-relaxed text-(--ros-text-secondary)">{{ step.desc }}</p>
                </div>
            </div>
        </section>

        <!-- Subscription Plans -->
        <section class="mx-auto max-w-7xl px-4 pb-8 sm:px-6 lg:px-8">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <span class="inline-flex items-center gap-1.5 text-xs font-semibold text-(--ros-primary)">
                        <CreditCard class="h-3.5 w-3.5" />
                        <span>SaaS Subscriptions</span>
                    </span>
                    <h2 class="mt-1 text-2xl font-bold tracking-tight text-(--ros-text-primary)">{{ t('home.plans_heading') }}</h2>
                </div>
                <div class="inline-flex rounded-xl border border-(--ros-border) bg-white p-1">
                    <button
                        type="button"
                        class="rounded-lg px-3.5 py-1.5 text-xs font-semibold transition"
                        :class="billingCycle === 'monthly' ? 'bg-(--ros-primary) text-white' : 'text-(--ros-text-secondary)'"
                        @click="billingCycle = 'monthly'"
                    >
                        {{ t('home.billing_monthly') }}
                    </button>
                    <button
                        type="button"
                        class="rounded-lg px-3.5 py-1.5 text-xs font-semibold transition"
                        :class="billingCycle === 'yearly' ? 'bg-(--ros-primary) text-white' : 'text-(--ros-text-secondary)'"
                        @click="billingCycle = 'yearly'"
                    >
                        {{ t('home.billing_yearly') }}
                    </button>
                </div>
            </div>

            <div class="mt-6 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <article
                    v-for="plan in plans"
                    :key="plan.id"
                    class="flex flex-col justify-between rounded-2xl border bg-white p-6"
                    :class="plan.is_featured ? 'border-(--ros-primary) ring-2 ring-blue-500/20' : 'border-(--ros-border)'"
                >
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <h3 class="text-base font-bold text-(--ros-text-primary)">{{ pickLocalized(plan.name) }}</h3>
                            <span
                                v-if="plan.is_featured"
                                class="inline-flex items-center gap-1 rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-(--ros-primary)"
                            >
                                <Sparkles class="h-3 w-3" />
                                Popular
                            </span>
                            <span v-else-if="plan.trial_days > 0" class="rounded-md bg-emerald-50 px-2 py-0.5 text-[11px] font-semibold text-(--ros-success)">
                                {{ t('home.trial_days', { days: plan.trial_days }) }}
                            </span>
                        </div>
                        <p class="mt-2 text-xs leading-relaxed text-(--ros-text-secondary)">{{ pickLocalized(plan.description) }}</p>
                        <div class="mt-4 flex items-baseline gap-1">
                            <span class="font-mono text-2xl font-bold text-(--ros-text-primary)">
                                {{ billingCycle === 'yearly' ? plan.price_yearly_formatted : plan.price_monthly_formatted }}
                            </span>
                            <span class="text-xs text-(--ros-text-secondary)">
                                {{ billingCycle === 'yearly' ? t('home.per_year') : t('home.per_month') }}
                            </span>
                        </div>
                        <ul class="mt-5 space-y-2 border-t border-(--ros-border) pt-4 text-xs text-(--ros-text-secondary)">
                            <li class="flex items-center gap-2"><Check class="h-3.5 w-3.5 text-(--ros-success)" />{{ t('home.quotas.menus', { count: plan.quotas.max_menus }) }}</li>
                            <li class="flex items-center gap-2"><Check class="h-3.5 w-3.5 text-(--ros-success)" />{{ t('home.quotas.products', { count: plan.quotas.max_products }) }}</li>
                            <li class="flex items-center gap-2"><Check class="h-3.5 w-3.5 text-(--ros-success)" />{{ t('home.quotas.staff', { count: plan.quotas.max_staff }) }}</li>
                            <li class="flex items-center gap-2"><Check class="h-3.5 w-3.5 text-(--ros-success)" />{{ t('home.quotas.tables', { count: plan.quotas.max_tables }) }}</li>
                        </ul>
                    </div>
                    <RouterLink
                        :to="{ path: '/register', query: { plan: plan.code, cycle: billingCycle } }"
                        class="mt-6 block rounded-xl px-4 py-2.5 text-center text-xs font-semibold text-white transition"
                        :class="plan.is_featured ? 'bg-(--ros-primary) hover:bg-(--ros-primary-hover)' : 'bg-(--ros-bg-dark) hover:bg-slate-800'"
                    >
                        {{ t('home.cta_register') }}
                    </RouterLink>
                </article>
            </div>
        </section>

        <!-- App Downloads (Android APK & iOS PWA) -->
        <AppDownloadSection />

        <!-- Developer Profile & Connect With Me -->
        <DeveloperProfileCard />
    </PublicLayout>
</template>
