<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { useI18n } from 'vue-i18n';
import {
    Armchair,
    ArrowUpRight,
    BarChart3,
    Building2,
    Calculator,
    Check,
    ChefHat,
    ClipboardList,
    Copy,
    CreditCard,
    ExternalLink,
    FilePlus2,
    FileText,
    Globe,
    History,
    Layers,
    Percent,
    QrCode,
    Receipt,
    RotateCcw,
    ShoppingBag,
    SlidersHorizontal,
    Tv,
    Users,
    Utensils,
    Vault,
} from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { api } from '@/services/api';
import { useAuthStore } from '@/stores/auth';

const { t } = useI18n();
const auth = useAuthStore();
const loading = ref(true);
const data = ref<Record<string, any> | null>(null);
const copiedSite = ref(false);

const publicMenuPath = computed(() =>
    auth.activeRestaurant?.slug ? `/m/${auth.activeRestaurant.slug}` : '/demos'
);

async function copyPublicUrl(): Promise<void> {
    try {
        const origin = typeof window !== 'undefined' ? window.location.origin : '';
        await navigator.clipboard?.writeText(`${origin}${publicMenuPath.value}`);
        copiedSite.value = true;
        window.setTimeout(() => {
            copiedSite.value = false;
        }, 2000);
    } catch {
        // Ignore clipboard denial in non-HTTPS test runners
    }
}

function quotaPercent(used: number, limit: number): number {
    if (!limit || limit <= 0) return 0;
    return Math.min(100, Math.round((used / limit) * 100));
}

const quotaBars = computed(() => {
    if (!data.value) return [];
    const k = data.value.kpis;
    const lim = data.value.quotas?.limits || {};
    return [
        { key: 'menus', labelKey: 'rest.dashboard_kpis.menus_quota', used: Number(k.menus || 0), limit: Number(lim.max_menus || 0) },
        { key: 'categories', labelKey: 'rest.dashboard_kpis.categories_quota', used: Number(k.categories || 0), limit: Number(lim.max_categories || 0) },
        { key: 'products', labelKey: 'rest.dashboard_kpis.products_quota', used: Number(k.products || 0), limit: Number(lim.max_products || 0) },
        { key: 'tables', labelKey: 'rest.dashboard_kpis.tables_quota', used: Number(k.tables || 0), limit: Number(lim.max_tables || 0) },
        { key: 'staff', labelKey: 'rest.dashboard_kpis.staff_quota', used: Number(k.staff || 0), limit: Number(lim.max_staff || 0) },
    ];
});

const moduleCards = computed(() => {
    const k = data.value?.kpis;
    return [
        { to: '/app/orders', icon: ClipboardList, labelKey: 'rest.nav.orders', stat: k?.orders_today, accent: 'bg-blue-500/15 text-(--ros-primary)' },
        { to: '/restaurant/pos', icon: Calculator, labelKey: 'rest.nav.pos', stat: null, accent: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400' },
        { to: '/restaurant/pos/registers', icon: Vault, labelKey: 'sidebar.pos_registers', stat: null, accent: 'bg-cyan-500/15 text-cyan-600 dark:text-cyan-400' },
        { to: '/restaurant/pos/orders', icon: History, labelKey: 'sidebar.pos_history', stat: null, accent: 'bg-slate-500/15 text-slate-700 dark:text-slate-300' },
        { to: '/restaurant/pos/refunds', icon: RotateCcw, labelKey: 'sidebar.pos_refunds', stat: null, accent: 'bg-rose-500/15 text-rose-600 dark:text-rose-400' },
        { to: '/restaurant/kitchen', icon: ChefHat, labelKey: 'rest.nav.kitchen', stat: null, accent: 'bg-amber-500/15 text-amber-600 dark:text-amber-400' },
        { to: '/app/menus', icon: Layers, labelKey: 'rest.nav.menus', stat: k?.menus, accent: 'bg-indigo-500/15 text-indigo-600 dark:text-indigo-400' },
        { to: '/app/catalog', icon: Utensils, labelKey: 'rest.nav.catalog', stat: k?.products, accent: 'bg-teal-500/15 text-teal-600 dark:text-teal-400' },
        { to: '/app/tables', icon: Armchair, labelKey: 'rest.nav.tables', stat: k?.tables, accent: 'bg-sky-500/15 text-sky-600 dark:text-sky-400' },
        { to: '/app/qr-codes', icon: QrCode, labelKey: 'rest.nav.qr_codes', stat: null, accent: 'bg-blue-500/15 text-(--ros-primary)' },
        { to: '/restaurant/signage', icon: Tv, labelKey: 'rest.nav.signage', stat: null, accent: 'bg-purple-500/15 text-purple-600 dark:text-purple-400' },
        { to: '/restaurant/invoices', icon: Receipt, labelKey: 'rest.nav.invoices', stat: null, accent: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400' },
        { to: '/restaurant/invoices/issue', icon: FilePlus2, labelKey: 'sidebar.invoice_issue', stat: null, accent: 'bg-teal-500/15 text-teal-600 dark:text-teal-400' },
        { to: '/app/analytics', icon: BarChart3, labelKey: 'rest.nav.analytics', stat: null, accent: 'bg-blue-500/15 text-(--ros-primary)' },
        { to: '/app/discounts', icon: Percent, labelKey: 'rest.nav.discounts', stat: k?.active_discounts, accent: 'bg-amber-500/15 text-amber-600 dark:text-amber-400' },
        { to: '/app/staff', icon: Users, labelKey: 'rest.nav.staff', stat: k?.staff, accent: 'bg-cyan-500/15 text-cyan-600 dark:text-cyan-400' },
        { to: '/app/profile', icon: Building2, labelKey: 'rest.nav.profile', stat: null, accent: 'bg-indigo-500/15 text-indigo-600 dark:text-indigo-400' },
        { to: '/app/settings', icon: SlidersHorizontal, labelKey: 'rest.nav.settings', stat: null, accent: 'bg-slate-500/15 text-slate-700 dark:text-slate-300' },
        { to: '/restaurant/billing', icon: CreditCard, labelKey: 'rest.nav.subscription_plans', stat: null, accent: 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400' },
        { to: '/app/billing', icon: CreditCard, labelKey: 'rest.nav.billing', stat: null, accent: 'bg-sky-500/15 text-sky-600 dark:text-sky-400' },
        { to: '/app/audit-logs', icon: FileText, labelKey: 'rest.nav.audit', stat: null, accent: 'bg-slate-500/15 text-slate-700 dark:text-slate-300' },
    ];
});

onMounted(async () => {
    loading.value = true;
    try {
        const res = await api.get('/restaurant/dashboard');
        data.value = res.data;
    } finally {
        loading.value = false;
    }
});
</script>

<template>
    <RestaurantLayout v-slot="{ darkTheme }">
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-2xl font-extrabold tracking-tight">{{ t('rest.nav.dashboard') }}</h2>
            </div>

            <SkeletonLoader v-if="loading" variant="kpis" :count="4" :dark="darkTheme" />

            <template v-else-if="data">
                <!-- Live Restaurant Public Site & Digital Menu Banner -->
                <div
                    class="flex flex-wrap items-center justify-between gap-4 rounded-3xl border p-5 sm:p-6"
                    :class="
                        darkTheme
                            ? 'border-teal-500/30 bg-gradient-to-br from-slate-900 via-slate-900 to-teal-950/40 text-white'
                            : 'ros-glass border-teal-500/25 bg-gradient-to-br from-white via-white to-teal-50/60'
                    "
                >
                    <div class="flex min-w-0 items-start gap-3.5">
                        <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-teal-500 to-blue-600 text-white shadow-md">
                            <Globe class="h-6 w-6" />
                        </span>
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <h3 class="text-base font-extrabold tracking-tight">{{ t('rest.dashboard_kpis.live_site_title') }}</h3>
                                <span
                                    v-if="auth.activeRestaurant?.slug"
                                    class="rounded-full px-2.5 py-0.5 font-mono text-[11px] font-bold"
                                    :class="darkTheme ? 'bg-white/10 text-teal-300' : 'bg-teal-500/15 text-teal-700'"
                                >
                                    {{ publicMenuPath }}
                                </span>
                            </div>
                            <p class="mt-1 max-w-2xl text-xs text-(--ros-text-secondary)">
                                {{ t('rest.dashboard_kpis.live_site_desc') }}
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <RouterLink
                            :to="publicMenuPath"
                            target="_blank"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-(--ros-primary) px-4 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-(--ros-primary-hover)"
                        >
                            <ExternalLink class="h-3.5 w-3.5" />
                            <span>{{ t('rest.dashboard_kpis.open_public_site') }}</span>
                        </RouterLink>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl border px-3.5 py-2.5 text-xs font-semibold transition"
                            :class="darkTheme ? 'border-slate-700 bg-slate-800 text-slate-200 hover:border-teal-400' : 'border-(--ros-border) bg-white text-(--ros-text-primary) hover:border-(--ros-primary)'"
                            @click="copyPublicUrl"
                        >
                            <Check v-if="copiedSite" class="h-3.5 w-3.5 text-emerald-500" />
                            <Copy v-else class="h-3.5 w-3.5" />
                            <span>{{ copiedSite ? t('rest.dashboard_kpis.link_copied') : t('rest.dashboard_kpis.copy_site_link') }}</span>
                        </button>
                        <RouterLink
                            to="/app/menus"
                            class="inline-flex items-center gap-1.5 rounded-xl border px-3.5 py-2.5 text-xs font-semibold transition"
                            :class="darkTheme ? 'border-slate-700 bg-slate-800 text-slate-200 hover:border-teal-400' : 'border-(--ros-border) bg-white text-(--ros-text-primary) hover:border-(--ros-primary)'"
                        >
                            <Layers class="h-3.5 w-3.5 text-(--ros-primary)" />
                            <span>{{ t('rest.dashboard_kpis.customize_website') }}</span>
                        </RouterLink>
                        <RouterLink
                            to="/app/profile"
                            class="inline-flex items-center gap-1.5 rounded-xl border px-3.5 py-2.5 text-xs font-semibold transition"
                            :class="darkTheme ? 'border-slate-700 bg-slate-800 text-slate-200 hover:border-teal-400' : 'border-(--ros-border) bg-white text-(--ros-text-primary) hover:border-(--ros-primary)'"
                        >
                            <Building2 class="h-3.5 w-3.5 text-emerald-500" />
                            <span>{{ t('rest.dashboard_kpis.edit_business_info') }}</span>
                        </RouterLink>
                    </div>
                </div>

                <!-- Primary Real KPIs -->
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div
                        class="rounded-3xl p-5 transition hover:-translate-y-0.5"
                        :class="darkTheme ? 'border border-white/10 bg-slate-900/90' : 'ros-glass'"
                    >
                        <div class="flex items-center justify-between text-xs font-semibold text-(--ros-text-secondary)">
                            <span>{{ t('rest.dashboard_kpis.products') }}</span>
                            <span class="flex h-9 w-9 items-center justify-center rounded-2xl bg-blue-500/15 text-(--ros-primary)">
                                <Utensils class="h-4 w-4" />
                            </span>
                        </div>
                        <p class="mt-3 text-2xl font-extrabold tabular-nums">
                            {{ data.kpis.products }}
                            <span class="text-xs font-normal text-(--ros-text-secondary)">/ {{ data.quotas.limits.max_products }}</span>
                        </p>
                        <p class="mt-1 text-xs font-medium text-(--ros-success)">
                            {{ t('rest.dashboard_kpis.available_suffix', { count: data.kpis.available_products }) }}
                        </p>
                    </div>

                    <div
                        class="rounded-3xl p-5 transition hover:-translate-y-0.5"
                        :class="darkTheme ? 'border border-white/10 bg-slate-900/90' : 'ros-glass'"
                    >
                        <div class="flex items-center justify-between text-xs font-semibold text-(--ros-text-secondary)">
                            <span>{{ t('rest.dashboard_kpis.categories') }}</span>
                            <span class="flex h-9 w-9 items-center justify-center rounded-2xl bg-cyan-500/15 text-(--ros-info)">
                                <Layers class="h-4 w-4" />
                            </span>
                        </div>
                        <p class="mt-3 text-2xl font-extrabold tabular-nums">{{ data.kpis.categories }}</p>
                        <p class="mt-1 text-xs text-(--ros-text-secondary)">
                            {{ t('rest.dashboard_kpis.menus_used', { used: data.kpis.menus, max: data.quotas.limits.max_menus }) }}
                        </p>
                    </div>

                    <div
                        class="rounded-3xl p-5 transition hover:-translate-y-0.5"
                        :class="darkTheme ? 'border border-white/10 bg-slate-900/90' : 'ros-glass'"
                    >
                        <div class="flex items-center justify-between text-xs font-semibold text-(--ros-text-secondary)">
                            <span>{{ t('rest.dashboard_kpis.staff_members') }}</span>
                            <span class="flex h-9 w-9 items-center justify-center rounded-2xl bg-amber-500/15 text-(--ros-warning)">
                                <Users class="h-4 w-4" />
                            </span>
                        </div>
                        <p class="mt-3 text-2xl font-extrabold tabular-nums">
                            {{ data.kpis.staff }}
                            <span class="text-xs font-normal text-(--ros-text-secondary)">/ {{ data.quotas.limits.max_staff }}</span>
                        </p>
                        <p class="mt-1 text-xs text-(--ros-text-secondary)">
                            {{ t('rest.dashboard_kpis.active_discounts', { count: data.kpis.active_discounts }) }}
                        </p>
                    </div>

                    <div
                        class="rounded-3xl p-5 transition hover:-translate-y-0.5"
                        :class="darkTheme ? 'border border-white/10 bg-slate-900/90' : 'ros-glass'"
                    >
                        <div class="flex items-center justify-between text-xs font-semibold text-(--ros-text-secondary)">
                            <span>{{ t('rest.dashboard_kpis.today_orders') }}</span>
                            <span class="flex h-9 w-9 items-center justify-center rounded-2xl bg-emerald-500/15 text-(--ros-success)">
                                <ShoppingBag class="h-4 w-4" />
                            </span>
                        </div>
                        <p class="mt-3 text-2xl font-extrabold tabular-nums">{{ data.kpis.orders_today }}</p>
                        <p class="mt-1 text-xs font-bold tabular-nums text-(--ros-success)">{{ data.kpis.revenue_today_formatted }}</p>
                    </div>
                </div>

                <!-- Subscription & Quota Progress Meters -->
                <div class="grid gap-6 lg:grid-cols-12">
                    <div
                        class="rounded-3xl p-6 lg:col-span-5"
                        :class="darkTheme ? 'border border-white/10 bg-slate-900/90' : 'ros-glass'"
                    >
                        <h3 class="text-base font-bold">{{ t('rest.dashboard_kpis.subscription_quotas') }}</h3>
                        <div class="mt-4 space-y-3 text-xs">
                            <div class="flex items-center justify-between rounded-2xl px-3.5 py-2.5" :class="darkTheme ? 'bg-slate-950/70' : 'bg-slate-100/80'">
                                <span class="text-(--ros-text-secondary)">{{ t('rest.dashboard_kpis.active_plan') }}</span>
                                <span class="font-bold text-(--ros-primary)">{{ data.subscription?.plan?.code || 'free_trial' }}</span>
                            </div>
                            <div class="flex items-center justify-between rounded-2xl px-3.5 py-2.5" :class="darkTheme ? 'bg-slate-950/70' : 'bg-slate-100/80'">
                                <span class="text-(--ros-text-secondary)">{{ t('rest.dashboard_kpis.subscription_status') }}</span>
                                <span class="font-semibold">{{ data.subscription?.status || 'pending' }}</span>
                            </div>
                            <div class="flex items-center justify-between rounded-2xl px-3.5 py-2.5" :class="darkTheme ? 'bg-slate-950/70' : 'bg-slate-100/80'">
                                <span class="text-(--ros-text-secondary)">{{ t('rest.dashboard_kpis.tables_used') }}</span>
                                <span class="font-bold tabular-nums">{{ data.kpis.tables }} / {{ data.quotas.limits.max_tables }}</span>
                            </div>
                        </div>
                        <div class="mt-5 flex flex-wrap gap-2.5">
                            <RouterLink
                                to="/restaurant/billing"
                                class="inline-flex items-center gap-1.5 rounded-full bg-(--ros-primary) px-4 py-2 text-xs font-bold text-white transition hover:bg-(--ros-primary-hover)"
                            >
                                <span>{{ t('rest.nav.subscription_plans') }}</span>
                                <ArrowUpRight class="h-3.5 w-3.5 rtl:-scale-x-100" />
                            </RouterLink>
                            <RouterLink
                                to="/app/billing"
                                class="inline-flex items-center gap-1.5 rounded-full border border-(--ros-border) px-4 py-2 text-xs font-semibold transition hover:border-(--ros-primary) dark:border-slate-700"
                            >
                                <span>{{ t('rest.dashboard_kpis.manage_billing') }}</span>
                            </RouterLink>
                        </div>
                    </div>

                    <div
                        class="rounded-3xl p-6 lg:col-span-7"
                        :class="darkTheme ? 'border border-white/10 bg-slate-900/90' : 'ros-glass'"
                    >
                        <h3 class="text-base font-bold">{{ t('dashboard.quota_overview') }}</h3>
                        <div class="mt-4 space-y-3.5">
                            <div v-for="q in quotaBars" :key="q.key" class="space-y-1.5 text-xs">
                                <div class="flex items-center justify-between font-medium">
                                    <span>{{ t(q.labelKey) }}</span>
                                    <span class="font-bold tabular-nums">{{ q.used }} / {{ q.limit }}</span>
                                </div>
                                <div class="h-2 w-full overflow-hidden rounded-full" :class="darkTheme ? 'bg-slate-800' : 'bg-slate-200/80'">
                                    <div
                                        class="h-full rounded-full transition-all duration-300"
                                        :class="quotaPercent(q.used, q.limit) >= 90 ? 'bg-(--ros-warning)' : 'bg-(--ros-primary)'"
                                        :style="{ width: `${quotaPercent(q.used, q.limit)}%` }"
                                    />
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Complete All-Modules Command Hub -->
                <section
                    class="rounded-3xl p-6"
                    :class="darkTheme ? 'border border-white/10 bg-slate-900/90' : 'ros-glass'"
                >
                    <div>
                        <h3 class="text-lg font-extrabold">{{ t('dashboard.quick_modules') }}</h3>
                        <p class="mt-1 text-xs text-(--ros-text-secondary)">{{ t('dashboard.quick_modules_desc') }}</p>
                    </div>

                    <div class="mt-5 grid gap-3 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4">
                        <RouterLink
                            v-for="mod in moduleCards"
                            :key="mod.to"
                            :to="mod.to"
                            class="group flex items-center justify-between gap-3 rounded-2xl border p-4 transition duration-150 hover:-translate-y-0.5 hover:border-(--ros-primary)"
                            :class="darkTheme ? 'border-slate-800 bg-slate-950/60 hover:bg-slate-950' : 'border-slate-200/70 bg-white/75 hover:bg-white'"
                        >
                            <div class="flex min-w-0 items-center gap-3">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl" :class="mod.accent">
                                    <component :is="mod.icon" class="h-4.5 w-4.5" />
                                </span>
                                <span class="truncate text-xs font-bold">{{ t(mod.labelKey) }}</span>
                            </div>
                            <span
                                v-if="mod.stat !== undefined && mod.stat !== null"
                                class="shrink-0 rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold tabular-nums text-(--ros-text-primary) dark:bg-slate-800 dark:text-slate-200"
                            >
                                {{ mod.stat }}
                            </span>
                            <ArrowUpRight v-else class="h-4 w-4 shrink-0 text-slate-400 transition group-hover:text-(--ros-primary) rtl:-scale-x-100" />
                        </RouterLink>
                    </div>
                </section>
            </template>
        </div>
    </RestaurantLayout>
</template>
