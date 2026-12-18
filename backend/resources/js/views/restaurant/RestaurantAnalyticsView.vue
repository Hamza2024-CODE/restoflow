<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { BarChart3, Clock, CreditCard, Download, QrCode, ShoppingBag, TrendingUp } from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { fetchAnalyticsOverview, type AnalyticsSummary } from '@/services/analyticsService';
import { formatMoney, pickLocalized } from '@/services/invoiceService';

const { t, locale } = useI18n();
const range = ref<'today' | '7d' | '30d' | '90d'>('30d');
const summary = ref<AnalyticsSummary | null>(null);
const loading = ref(true);
const errorMsg = ref('');

const maxHourlyRevenue = computed(() => {
    const hrs = summary.value?.hourly_distribution || [];
    return Math.max(1, ...hrs.map((h) => h.revenue_minor));
});

async function load(): Promise<void> {
    loading.value = true;
    errorMsg.value = '';
    try {
        summary.value = await fetchAnalyticsOverview(range.value);
    } catch {
        errorMsg.value = 'Unable to load analytics report.';
    } finally {
        loading.value = false;
    }
}

function exportCsv(): void {
    if (!summary.value) return;
    const rows = [
        ['Metric', 'Value'],
        ['Range', summary.value.range],
        ['Orders Count', String(summary.value.kpis.orders_count)],
        ['Gross Revenue Minor', String(summary.value.kpis.gross_revenue_minor)],
        ['Net Revenue Minor', String(summary.value.kpis.net_revenue_minor)],
        ['Refunds Minor', String(summary.value.kpis.refunds_minor)],
        ['QR Scans', String(summary.value.kpis.qr_scans_count)],
    ];
    const csv = rows.map((r) => r.join(',')).join('\n');
    const blob = new Blob([csv], { type: 'text/csv;charset=utf-8' });
    const url = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = url;
    a.download = `restoflow-analytics-${summary.value.range}.csv`;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
}

onMounted(load);
</script>

<template>
    <RestaurantLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="flex items-center gap-2.5 text-2xl font-bold text-(--ros-text-primary)">
                        <BarChart3 class="h-6 w-6 text-(--ros-primary)" />
                        {{ t('analytics.title') }}
                    </h1>
                    <p class="mt-1 text-sm text-(--ros-text-secondary)">{{ t('analytics.subtitle') }}</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <select v-model="range" class="rounded-xl border border-(--ros-border) bg-white px-3.5 py-2 text-sm" @change="load">
                        <option value="today">{{ t('analytics.range_today') }}</option>
                        <option value="7d">{{ t('analytics.range_7d') }}</option>
                        <option value="30d">{{ t('analytics.range_30d') }}</option>
                        <option value="90d">{{ t('analytics.range_90d') }}</option>
                    </select>
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl border border-(--ros-border) bg-white px-4 py-2 text-sm font-semibold hover:border-(--ros-primary)"
                        @click="exportCsv"
                    >
                        <Download class="h-4 w-4" />
                        {{ t('analytics.export_csv') }}
                    </button>
                </div>
            </div>

            <p v-if="errorMsg" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ errorMsg }}</p>
            <SkeletonLoader v-else-if="loading" variant="kpis" :count="4" />

            <template v-else-if="summary">
                <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                        <div class="flex items-center justify-between text-xs font-medium text-(--ros-text-secondary)">
                            <span>{{ t('analytics.net_revenue') }}</span>
                            <TrendingUp class="h-4 w-4 text-(--ros-success)" />
                        </div>
                        <p class="mt-2 font-mono text-2xl font-bold text-(--ros-text-primary)">
                            {{ formatMoney(summary.kpis.net_revenue_minor, summary.currency_code, summary.currency_minor_unit, locale) }}
                        </p>
                    </div>
                    <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                        <div class="flex items-center justify-between text-xs font-medium text-(--ros-text-secondary)">
                            <span>{{ t('analytics.orders') }}</span>
                            <ShoppingBag class="h-4 w-4 text-(--ros-primary)" />
                        </div>
                        <p class="mt-2 font-mono text-2xl font-bold text-(--ros-text-primary)">{{ summary.kpis.orders_count }}</p>
                    </div>
                    <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                        <div class="flex items-center justify-between text-xs font-medium text-(--ros-text-secondary)">
                            <span>{{ t('analytics.avg_prep') }}</span>
                            <Clock class="h-4 w-4 text-(--ros-warning)" />
                        </div>
                        <p class="mt-2 font-mono text-2xl font-bold text-(--ros-text-primary)">{{ summary.kpis.avg_kitchen_prep_minutes }}m</p>
                    </div>
                    <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                        <div class="flex items-center justify-between text-xs font-medium text-(--ros-text-secondary)">
                            <span>{{ t('analytics.qr_conversion') }}</span>
                            <QrCode class="h-4 w-4 text-(--ros-info)" />
                        </div>
                        <p class="mt-2 font-mono text-2xl font-bold text-(--ros-text-primary)">{{ summary.kpis.qr_conversion_pct }}%</p>
                    </div>
                </div>

                <!-- Hourly Peak Chart -->
                <section class="rounded-2xl border border-(--ros-border) bg-white p-5">
                    <h2 class="text-base font-bold text-(--ros-text-primary)">{{ t('analytics.hourly_peaks') }}</h2>
                    <div class="mt-4 flex h-40 items-end gap-1">
                        <div
                            v-for="slot in summary.hourly_distribution"
                            :key="slot.hour"
                            class="flex flex-1 flex-col items-center gap-1"
                        >
                            <div
                                class="w-full rounded-t bg-(--ros-primary) transition-all"
                                :style="{ height: `${Math.max(4, Math.round((slot.revenue_minor / maxHourlyRevenue) * 100))}%` }"
                                :title="`${slot.hour}:00 - ${slot.orders} orders`"
                            />
                            <span class="font-mono text-[10px] text-(--ros-text-secondary)">{{ slot.hour }}</span>
                        </div>
                    </div>
                </section>

                <div class="grid gap-5 lg:grid-cols-2">
                    <section class="rounded-2xl border border-(--ros-border) bg-white p-5">
                        <h2 class="text-base font-bold">{{ t('analytics.top_products') }}</h2>
                        <ul class="mt-3 divide-y divide-(--ros-border) text-sm">
                            <li v-for="prod in summary.top_products" :key="String(prod.product_id)" class="flex items-center justify-between py-2.5">
                                <span>{{ pickLocalized(prod.name, locale) }} <span class="text-xs text-(--ros-text-secondary)">({{ prod.quantity_sold }})</span></span>
                                <span class="font-mono font-semibold">{{ formatMoney(prod.revenue_minor, summary.currency_code, summary.currency_minor_unit, locale) }}</span>
                            </li>
                        </ul>
                    </section>

                    <section class="rounded-2xl border border-(--ros-border) bg-white p-5">
                        <h2 class="flex items-center gap-2 text-base font-bold">
                            <CreditCard class="h-4 w-4 text-(--ros-primary)" />
                            {{ t('analytics.payment_methods') }}
                        </h2>
                        <ul class="mt-3 divide-y divide-(--ros-border) text-sm">
                            <li v-for="pm in summary.payment_methods" :key="pm.method" class="flex items-center justify-between py-2.5">
                                <span class="font-mono uppercase">{{ pm.method }} ({{ pm.count }})</span>
                                <span class="font-mono font-semibold">{{ formatMoney(pm.amount_minor, summary.currency_code, summary.currency_minor_unit, locale) }}</span>
                            </li>
                        </ul>
                    </section>
                </div>
            </template>
        </div>
    </RestaurantLayout>
</template>
