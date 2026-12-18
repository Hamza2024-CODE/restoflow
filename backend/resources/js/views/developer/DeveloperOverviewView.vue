<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Activity, AlertTriangle, Building2, CheckCircle2, Clock, CreditCard, LifeBuoy, RefreshCw } from 'lucide-vue-next';
import DeveloperLayout from '@/components/DeveloperLayout.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const loading = ref(true);
const dashboard = ref<Record<string, any> | null>(null);
const health = ref<Record<string, any> | null>(null);

async function load(): Promise<void> {
    loading.value = true;
    try {
        const [dashRes, healthRes] = await Promise.all([
            api.get('/developer/dashboard'),
            api.get('/developer/system/health'),
        ]);
        dashboard.value = dashRes.data;
        health.value = healthRes.data;
    } finally {
        loading.value = false;
    }
}

onMounted(load);
</script>

<template>
    <DeveloperLayout>
        <div class="flex items-center justify-between">
            <h2 class="text-xl font-bold text-(--ros-text-primary)">{{ t('dev.nav.overview') }}</h2>
            <button
                type="button"
                class="inline-flex items-center gap-1.5 rounded-xl border border-(--ros-border) bg-white px-3.5 py-2 text-xs font-semibold text-(--ros-text-primary) hover:bg-slate-50"
                @click="load"
            >
                <RefreshCw class="h-3.5 w-3.5" :class="loading ? 'animate-spin' : ''" />
                <span>{{ t('dev.actions.refresh') }}</span>
            </button>
        </div>

        <div v-if="dashboard" class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-(--ros-text-secondary)">{{ t('dev.kpis.total_restaurants') }}</span>
                    <Building2 class="h-4 w-4 text-(--ros-primary)" />
                </div>
                <p class="mt-2 text-2xl font-bold text-(--ros-text-primary)">{{ dashboard.kpis.total_restaurants }}</p>
            </div>

            <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-(--ros-text-secondary)">{{ t('dev.kpis.pending_approvals') }}</span>
                    <Clock class="h-4 w-4 text-(--ros-warning)" />
                </div>
                <p class="mt-2 text-2xl font-bold text-(--ros-warning)">{{ dashboard.kpis.pending_approvals }}</p>
            </div>

            <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-(--ros-text-secondary)">{{ t('dev.kpis.pending_payments') }}</span>
                    <CreditCard class="h-4 w-4 text-(--ros-info)" />
                </div>
                <p class="mt-2 text-2xl font-bold text-(--ros-primary)">{{ dashboard.kpis.pending_payments }}</p>
            </div>

            <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-(--ros-text-secondary)">{{ t('dev.kpis.estimated_mrr') }}</span>
                    <CheckCircle2 class="h-4 w-4 text-(--ros-success)" />
                </div>
                <p class="mt-2 text-2xl font-bold text-(--ros-success)">{{ dashboard.kpis.estimated_mrr_formatted }}</p>
            </div>

            <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-(--ros-text-secondary)">{{ t('dev.kpis.active_subscriptions') }}</span>
                    <Activity class="h-4 w-4 text-(--ros-success)" />
                </div>
                <p class="mt-2 text-2xl font-bold text-(--ros-text-primary)">{{ dashboard.kpis.active_subscriptions }}</p>
            </div>

            <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-(--ros-text-secondary)">{{ t('dev.kpis.open_tickets') }}</span>
                    <LifeBuoy class="h-4 w-4 text-(--ros-primary)" />
                </div>
                <p class="mt-2 text-2xl font-bold text-(--ros-text-primary)">{{ dashboard.kpis.open_support_tickets }}</p>
            </div>

            <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-(--ros-text-secondary)">{{ t('dev.kpis.new_inquiries') }}</span>
                    <LifeBuoy class="h-4 w-4 text-(--ros-info)" />
                </div>
                <p class="mt-2 text-2xl font-bold text-(--ros-text-primary)">{{ dashboard.kpis.new_contact_inquiries }}</p>
            </div>

            <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                <div class="flex items-center justify-between">
                    <span class="text-xs font-medium text-(--ros-text-secondary)">{{ t('dev.kpis.security_alerts') }}</span>
                    <AlertTriangle class="h-4 w-4 text-(--ros-danger)" />
                </div>
                <p class="mt-2 text-2xl font-bold text-(--ros-danger)">{{ dashboard.kpis.security_alerts_24h }}</p>
            </div>
        </div>

        <div v-if="health" class="mt-6 rounded-2xl border border-(--ros-border) bg-white p-5">
            <h3 class="text-sm font-bold text-(--ros-text-primary)">{{ t('dashboard.platform_metrics') }}</h3>
            <dl class="mt-4 grid gap-4 text-xs sm:grid-cols-4">
                <div>
                    <dt class="text-(--ros-text-secondary)">PHP Runtime</dt>
                    <dd class="mt-1 font-mono font-semibold">{{ health.php_version }}</dd>
                </div>
                <div>
                    <dt class="text-(--ros-text-secondary)">Laravel Core</dt>
                    <dd class="mt-1 font-mono font-semibold">{{ health.laravel_version }}</dd>
                </div>
                <div>
                    <dt class="text-(--ros-text-secondary)">MySQL / DB Engine</dt>
                    <dd class="mt-1 font-mono font-semibold">{{ health.database_version }}</dd>
                </div>
                <div>
                    <dt class="text-(--ros-text-secondary)">Total Audit Entries</dt>
                    <dd class="mt-1 font-mono font-semibold">{{ health.counts?.audit_logs }}</dd>
                </div>
            </dl>
        </div>

        <div v-if="dashboard" class="mt-6 grid gap-6 lg:grid-cols-2">
            <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                <h3 class="text-sm font-bold text-(--ros-text-primary)">Recent Restaurants</h3>
                <div class="mt-4 divide-y divide-(--ros-border)">
                    <div v-for="r in dashboard.recent_restaurants" :key="r.id" class="flex items-center justify-between py-2.5 text-xs">
                        <div>
                            <p class="font-semibold text-(--ros-text-primary)">{{ r.name }}</p>
                            <p class="text-(--ros-text-secondary)">{{ r.city }} — {{ r.email }}</p>
                        </div>
                        <span class="rounded-full bg-slate-100 px-2.5 py-0.5 font-mono text-[11px] font-semibold">{{ r.status }}</span>
                    </div>
                </div>
            </div>

            <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                <h3 class="text-sm font-bold text-(--ros-text-primary)">Recent Audit Activity</h3>
                <div class="mt-4 divide-y divide-(--ros-border)">
                    <div v-for="log in dashboard.recent_audit_logs" :key="log.id" class="flex items-center justify-between py-2.5 text-xs">
                        <div>
                            <p class="font-mono font-semibold text-(--ros-text-primary)">{{ log.action }}</p>
                            <p class="text-(--ros-text-secondary)">{{ log.actor?.email || log.actor_type }}</p>
                        </div>
                        <span class="font-mono text-[11px] text-(--ros-text-secondary)">{{ log.ip_address }}</span>
                    </div>
                </div>
            </div>
        </div>
    </DeveloperLayout>
</template>
