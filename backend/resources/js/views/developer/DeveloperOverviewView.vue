<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { useI18n } from 'vue-i18n';
import {
    Activity,
    AlertTriangle,
    ArrowUpRight,
    Building2,
    CheckCircle2,
    CheckSquare,
    Clock,
    CreditCard,
    FileText,
    LifeBuoy,
    RefreshCw,
    Server,
    Settings,
    ShieldAlert,
    Users,
} from 'lucide-vue-next';
import DeveloperLayout from '@/components/DeveloperLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { useScrollEffects } from '@/composables/useScrollEffects';
import { api } from '@/services/api';

const { t } = useI18n();
const devRoot = ref<HTMLElement | null>(null);
const { refresh } = useScrollEffects(devRoot);
const loading = ref(true);
const dashboard = ref<Record<string, any> | null>(null);
const health = ref<Record<string, any> | null>(null);

const governanceModules = computed(() => {
    const k = dashboard.value?.kpis;
    return [
        { to: '/developer/restaurants', icon: Building2, labelKey: 'dev.nav.restaurants', badge: k?.pending_approvals },
        { to: '/developer/subscriptions', icon: CreditCard, labelKey: 'dev.nav.subscriptions', badge: k?.active_subscriptions },
        { to: '/developer/payments', icon: CheckSquare, labelKey: 'dev.nav.payments', badge: k?.pending_payments },
        { to: '/developer/users', icon: Users, labelKey: 'dev.nav.users', badge: null },
        { to: '/developer/support', icon: LifeBuoy, labelKey: 'dev.nav.support', badge: (Number(k?.open_support_tickets || 0) + Number(k?.new_contact_inquiries || 0)) || null },
        { to: '/developer/audit', icon: FileText, labelKey: 'dev.nav.audit', badge: k?.security_alerts_24h },
        { to: '/developer/settings', icon: Settings, labelKey: 'dev.nav.settings', badge: null },
    ];
});

async function load(): Promise<void> {
    loading.value = true;
    try {
        const [dashRes, healthRes] = await Promise.all([
            api.get('/developer/dashboard'),
            api.get('/developer/system/health'),
        ]);
        dashboard.value = dashRes.data;
        health.value = healthRes.data;
        await nextTick();
        refresh();
    } finally {
        loading.value = false;
    }
}

onMounted(load);
</script>

<template>
    <DeveloperLayout>
        <div ref="devRoot" class="space-y-6">
            <div class="ros-glass-dark scroll-reveal flex flex-wrap items-center justify-between gap-4 rounded-3xl p-6 text-white sm:p-8">
                <div>
                    <p class="text-xs font-semibold text-emerald-400">{{ t('dev.overview.governance_badge') }}</p>
                    <h2 class="mt-1 text-2xl font-bold tracking-tight sm:text-3xl">{{ t('dev.nav.overview') }}</h2>
                </div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <RouterLink
                        to="/developer/restaurants"
                        class="inline-flex items-center gap-1.5 rounded-full bg-teal-600 px-4 py-2 text-xs font-semibold text-white transition hover:bg-teal-500"
                    >
                        <span>{{ t('dev.nav.restaurants') }}</span>
                        <ArrowUpRight class="h-3.5 w-3.5 rtl:-scale-x-100" />
                    </RouterLink>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-full border border-slate-700 bg-slate-800 px-4 py-2 text-xs font-semibold text-white transition hover:bg-slate-700"
                        @click="load"
                    >
                        <RefreshCw class="h-3.5 w-3.5" :class="loading ? 'animate-spin' : ''" />
                        <span>{{ t('dev.actions.refresh') }}</span>
                    </button>
                </div>
            </div>

            <SkeletonLoader v-if="loading && !dashboard" variant="kpis" :count="8" />

            <template v-else-if="dashboard">
                <div class="scroll-stagger-group grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                    <div class="ros-glass scroll-stagger-item rounded-3xl p-6">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-(--ros-text-secondary)">{{ t('dev.kpis.total_restaurants') }}</span>
                            <span class="flex h-9 w-9 items-center justify-center rounded-2xl bg-blue-50 text-(--ros-primary)">
                                <Building2 class="h-4 w-4" />
                            </span>
                        </div>
                        <p class="mt-3 text-3xl font-extrabold tabular-nums text-(--ros-text-primary)">{{ dashboard.kpis.total_restaurants }}</p>
                    </div>

                    <div class="ros-glass scroll-stagger-item rounded-3xl p-6">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-(--ros-text-secondary)">{{ t('dev.kpis.pending_approvals') }}</span>
                            <span class="flex h-9 w-9 items-center justify-center rounded-2xl bg-amber-500/15 text-(--ros-warning)">
                                <Clock class="h-4 w-4" />
                            </span>
                        </div>
                        <p class="mt-3 text-3xl font-extrabold tabular-nums text-(--ros-warning)">{{ dashboard.kpis.pending_approvals }}</p>
                    </div>

                    <div class="ros-glass scroll-stagger-item rounded-3xl p-6">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-(--ros-text-secondary)">{{ t('dev.kpis.pending_payments') }}</span>
                            <span class="flex h-9 w-9 items-center justify-center rounded-2xl bg-cyan-500/15 text-(--ros-info)">
                                <CreditCard class="h-4 w-4" />
                            </span>
                        </div>
                        <p class="mt-3 text-3xl font-extrabold tabular-nums text-(--ros-primary)">{{ dashboard.kpis.pending_payments }}</p>
                    </div>

                    <div class="ros-glass scroll-stagger-item rounded-3xl p-6">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-(--ros-text-secondary)">{{ t('dev.kpis.estimated_mrr') }}</span>
                            <span class="flex h-9 w-9 items-center justify-center rounded-2xl bg-emerald-500/15 text-(--ros-success)">
                                <CheckCircle2 class="h-4 w-4" />
                            </span>
                        </div>
                        <p class="mt-3 text-3xl font-extrabold tabular-nums text-(--ros-success)">{{ dashboard.kpis.estimated_mrr_formatted }}</p>
                    </div>

                    <div class="ros-glass scroll-stagger-item rounded-3xl p-6">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-(--ros-text-secondary)">{{ t('dev.kpis.active_subscriptions') }}</span>
                            <span class="flex h-9 w-9 items-center justify-center rounded-2xl bg-emerald-500/15 text-(--ros-success)">
                                <Activity class="h-4 w-4" />
                            </span>
                        </div>
                        <p class="mt-3 text-3xl font-extrabold tabular-nums text-(--ros-text-primary)">{{ dashboard.kpis.active_subscriptions }}</p>
                    </div>

                    <div class="ros-glass scroll-stagger-item rounded-3xl p-6">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-(--ros-text-secondary)">{{ t('dev.kpis.open_tickets') }}</span>
                            <span class="flex h-9 w-9 items-center justify-center rounded-2xl bg-blue-500/15 text-(--ros-primary)">
                                <LifeBuoy class="h-4 w-4" />
                            </span>
                        </div>
                        <p class="mt-3 text-3xl font-extrabold tabular-nums text-(--ros-text-primary)">{{ dashboard.kpis.open_support_tickets }}</p>
                    </div>

                    <div class="ros-glass scroll-stagger-item rounded-3xl p-6">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-(--ros-text-secondary)">{{ t('dev.kpis.new_inquiries') }}</span>
                            <span class="flex h-9 w-9 items-center justify-center rounded-2xl bg-cyan-500/15 text-(--ros-info)">
                                <LifeBuoy class="h-4 w-4" />
                            </span>
                        </div>
                        <p class="mt-3 text-3xl font-extrabold tabular-nums text-(--ros-text-primary)">{{ dashboard.kpis.new_contact_inquiries }}</p>
                    </div>

                    <div class="ros-glass scroll-stagger-item rounded-3xl p-6">
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-semibold text-(--ros-text-secondary)">{{ t('dev.kpis.security_alerts') }}</span>
                            <span class="flex h-9 w-9 items-center justify-center rounded-2xl bg-red-500/15 text-(--ros-danger)">
                                <AlertTriangle class="h-4 w-4" />
                            </span>
                        </div>
                        <p class="mt-3 text-3xl font-extrabold tabular-nums text-(--ros-danger)">{{ dashboard.kpis.security_alerts_24h }}</p>
                    </div>
                </div>

                <!-- Governance Modules Hub -->
                <div class="ros-glass scroll-reveal rounded-3xl p-6">
                    <h3 class="text-base font-bold text-(--ros-text-primary)">{{ t('dev.overview.quick_governance') }}</h3>
                    <p class="mt-1 text-xs text-(--ros-text-secondary)">{{ t('dev.overview.quick_governance_subtitle') }}</p>
                    <div class="mt-4 grid gap-3 sm:grid-cols-2 md:grid-cols-3 xl:grid-cols-4">
                        <RouterLink
                            v-for="mod in governanceModules"
                            :key="mod.to"
                            :to="mod.to"
                            class="group flex items-center justify-between gap-3 rounded-2xl border border-slate-200/70 bg-white/80 p-4 transition hover:-translate-y-0.5 hover:border-(--ros-primary) hover:bg-white"
                        >
                            <div class="flex min-w-0 items-center gap-3">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-blue-500/10 text-(--ros-primary)">
                                    <component :is="mod.icon" class="h-4 w-4" />
                                </span>
                                <span class="truncate text-xs font-bold text-(--ros-text-primary)">{{ t(mod.labelKey) }}</span>
                            </div>
                            <span v-if="mod.badge !== undefined && mod.badge !== null" class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold tabular-nums text-(--ros-text-primary)">
                                {{ mod.badge }}
                            </span>
                            <ArrowUpRight v-else class="h-4 w-4 shrink-0 text-slate-400 transition group-hover:text-(--ros-primary) rtl:-scale-x-100" />
                        </RouterLink>
                    </div>
                </div>
            </template>

            <div v-if="health" class="ros-glass scroll-reveal rounded-3xl p-6">
                <div class="flex items-center gap-2.5">
                    <Server class="h-5 w-5 text-(--ros-primary)" />
                    <h3 class="text-base font-bold text-(--ros-text-primary)">{{ t('dashboard.platform_metrics') }}</h3>
                </div>
                <dl class="mt-4 grid gap-4 text-xs sm:grid-cols-2 lg:grid-cols-4">
                    <div class="rounded-2xl bg-(--ros-bg-light) p-4">
                        <dt class="text-(--ros-text-secondary)">{{ t('dev.overview.php_runtime') }}</dt>
                        <dd class="mt-1 font-mono text-sm font-bold">{{ health.php_version }}</dd>
                    </div>
                    <div class="rounded-2xl bg-(--ros-bg-light) p-4">
                        <dt class="text-(--ros-text-secondary)">{{ t('dev.overview.laravel_core') }}</dt>
                        <dd class="mt-1 font-mono text-sm font-bold">{{ health.laravel_version }}</dd>
                    </div>
                    <div class="rounded-2xl bg-(--ros-bg-light) p-4">
                        <dt class="text-(--ros-text-secondary)">{{ t('dev.overview.database_engine') }}</dt>
                        <dd class="mt-1 font-mono text-sm font-bold">{{ health.database_version }}</dd>
                    </div>
                    <div class="rounded-2xl bg-(--ros-bg-light) p-4">
                        <dt class="text-(--ros-text-secondary)">{{ t('dev.overview.total_audit_entries') }}</dt>
                        <dd class="mt-1 text-sm font-bold tabular-nums">{{ health.counts?.audit_logs }}</dd>
                    </div>
                </dl>
            </div>

            <div v-if="dashboard" class="scroll-stagger-group grid gap-6 lg:grid-cols-2">
                <div class="ros-glass scroll-stagger-item rounded-3xl p-6">
                    <h3 class="text-base font-bold text-(--ros-text-primary)">{{ t('dev.overview.recent_restaurants') }}</h3>
                    <div class="mt-4 divide-y divide-(--ros-border)">
                        <div v-for="r in dashboard.recent_restaurants" :key="r.id" class="flex items-center justify-between py-3 text-xs">
                            <div>
                                <p class="font-bold text-(--ros-text-primary)">{{ r.name }}</p>
                                <p class="text-(--ros-text-secondary)">{{ r.city }} — {{ r.email }}</p>
                            </div>
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-[11px] font-semibold">{{ r.status }}</span>
                        </div>
                    </div>
                </div>

                <div class="ros-glass scroll-stagger-item rounded-3xl p-6">
                    <h3 class="flex items-center gap-2 text-base font-bold text-(--ros-text-primary)">
                        <ShieldAlert class="h-4 w-4 text-(--ros-primary)" />
                        {{ t('dev.overview.recent_audit_activity') }}
                    </h3>
                    <div class="mt-4 divide-y divide-(--ros-border)">
                        <div v-for="log in dashboard.recent_audit_logs" :key="log.id" class="flex items-center justify-between py-3 text-xs">
                            <div>
                                <p class="font-mono font-bold text-(--ros-text-primary)">{{ log.action }}</p>
                                <p class="text-(--ros-text-secondary)">{{ log.actor?.email || log.actor_type }}</p>
                            </div>
                            <span class="font-mono text-[11px] text-(--ros-text-secondary)">{{ log.ip_address }}</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </DeveloperLayout>
</template>
