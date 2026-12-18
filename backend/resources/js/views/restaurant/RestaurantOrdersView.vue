<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import {
    BellRing,
    CheckCircle2,
    ClipboardList,
    Clock,
    Eye,
    Flame,
    PackageCheck,
    RefreshCw,
    Search,
    X,
    XCircle,
} from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import { ORDER_STATUS_SEMANTICS } from '@/theme/colors';
import { api } from '@/services/api';
import type { LocalizedText, TenantOrderRecord } from '@/types';

const { t, locale } = useI18n();

const orders = ref<TenantOrderRecord[]>([]);
const selectedOrder = ref<TenantOrderRecord | null>(null);
const filterStatus = ref('');
const filterType = ref('');
const search = ref('');
const loading = ref(true);
const error = ref<string | null>(null);
const rejectReason = ref('');

function pickLocalized(map: LocalizedText | null | undefined, fallback = ''): string {
    if (!map) return fallback;
    return map[locale.value] || map.en || map.fr || map.ar || fallback;
}

function formatPrice(minor: number, currency = 'DZD'): string {
    return `${(minor / 100).toFixed(2)} ${currency}`;
}

function semanticFor(status: TenantOrderRecord['status']) {
    if (status === 'pending') return ORDER_STATUS_SEMANTICS.pending;
    if (status === 'accepted') return ORDER_STATUS_SEMANTICS.confirmed;
    if (status === 'preparing') return ORDER_STATUS_SEMANTICS.preparing;
    if (status === 'ready') return ORDER_STATUS_SEMANTICS.ready;
    if (status === 'completed') return ORDER_STATUS_SEMANTICS.delivered;
    return ORDER_STATUS_SEMANTICS.cancelled;
}

function iconFor(status: string) {
    if (status === 'pending') return Clock;
    if (status === 'accepted') return CheckCircle2;
    if (status === 'preparing') return Flame;
    if (status === 'ready') return BellRing;
    if (status === 'completed') return PackageCheck;
    return XCircle;
}

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const res = await api.get('/restaurant/orders', {
            params: {
                status: filterStatus.value || undefined,
                order_type: filterType.value || undefined,
                search: search.value || undefined,
            },
        });
        orders.value = res.data.data || [];
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to load orders.';
    } finally {
        loading.value = false;
    }
}

async function openDetails(order: TenantOrderRecord): Promise<void> {
    error.value = null;
    try {
        const res = await api.get(`/restaurant/orders/${order.id}`);
        selectedOrder.value = res.data.data;
        rejectReason.value = '';
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to load order details.';
    }
}

async function transitionOrder(order: TenantOrderRecord, nextStatus: TenantOrderRecord['status']): Promise<void> {
    error.value = null;
    try {
        const res = await api.patch(`/restaurant/orders/${order.id}/status`, {
            status: nextStatus,
            rejection_reason: nextStatus === 'rejected' ? (rejectReason.value.trim() || 'Rejected by restaurant') : undefined,
        });
        selectedOrder.value = res.data.data;
        await load();
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to change order status.';
    }
}

onMounted(load);
</script>

<template>
    <RestaurantLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-(--ros-text-primary) dark:text-white">
                        {{ t('orders.title') }}
                    </h1>
                    <p class="mt-1 text-sm text-(--ros-text-secondary) dark:text-slate-400">
                        {{ t('orders.subtitle') }}
                    </p>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl border border-(--ros-border) bg-white px-4 py-2 text-xs font-semibold hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-900"
                    @click="load"
                >
                    <RefreshCw class="h-3.5 w-3.5" /> {{ t('admin.actions.refresh') }}
                </button>
            </div>

            <div
                v-if="error"
                class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm font-medium text-red-700 dark:text-red-300"
            >
                {{ error }}
            </div>

            <div class="flex flex-wrap items-center gap-3 rounded-2xl border border-(--ros-border) bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <div class="relative flex-1 min-w-[200px]">
                    <Search class="pointer-events-none absolute top-1/2 h-4 w-4 -translate-y-1/2 start-3 text-(--ros-text-secondary)" />
                    <input
                        v-model="search"
                        type="search"
                        :placeholder="t('orders.search_placeholder')"
                        class="w-full rounded-xl border border-(--ros-border) py-2 ps-9 pe-3 text-xs dark:border-slate-700 dark:bg-slate-800"
                        @keyup.enter="load"
                    />
                </div>
                <select v-model="filterStatus" class="rounded-xl border border-(--ros-border) px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-800" @change="load">
                    <option value="">{{ t('orders.all_statuses') }}</option>
                    <option value="pending">{{ t('orders.status_pending') }}</option>
                    <option value="accepted">{{ t('orders.status_accepted') }}</option>
                    <option value="preparing">{{ t('orders.status_preparing') }}</option>
                    <option value="ready">{{ t('orders.status_ready') }}</option>
                    <option value="completed">{{ t('orders.status_completed') }}</option>
                    <option value="rejected">{{ t('orders.status_rejected') }}</option>
                    <option value="cancelled">{{ t('orders.status_cancelled') }}</option>
                </select>
                <select v-model="filterType" class="rounded-xl border border-(--ros-border) px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-800" @change="load">
                    <option value="">{{ t('orders.all_types') }}</option>
                    <option value="dine_in">{{ t('orders.type_dine_in') }}</option>
                    <option value="takeaway">{{ t('orders.type_takeaway') }}</option>
                    <option value="pickup">{{ t('orders.type_pickup') }}</option>
                </select>
            </div>

            <div v-if="loading" class="h-64 animate-pulse rounded-2xl border border-(--ros-border) bg-white dark:border-slate-800 dark:bg-slate-900" />

            <div
                v-else-if="orders.length === 0"
                class="rounded-2xl border border-dashed border-(--ros-border) bg-white p-12 text-center dark:border-slate-800 dark:bg-slate-900"
            >
                <ClipboardList class="mx-auto h-10 w-10 text-(--ros-text-secondary)" />
                <p class="mt-3 text-sm font-medium text-(--ros-text-secondary)">{{ t('orders.empty') }}</p>
            </div>

            <div v-else class="overflow-x-auto rounded-2xl border border-(--ros-border) bg-white dark:border-slate-800 dark:bg-slate-900">
                <table class="min-w-full divide-y divide-(--ros-border) text-start text-xs dark:divide-slate-800">
                    <thead class="bg-slate-50 dark:bg-slate-800/50">
                        <tr>
                            <th class="px-4 py-3 font-semibold text-(--ros-text-secondary)">{{ t('orders.order_number') }}</th>
                            <th class="px-4 py-3 font-semibold text-(--ros-text-secondary)">{{ t('orders.customer') }}</th>
                            <th class="px-4 py-3 font-semibold text-(--ros-text-secondary)">{{ t('orders.table') }}</th>
                            <th class="px-4 py-3 font-semibold text-(--ros-text-secondary)">{{ t('orders.total') }}</th>
                            <th class="px-4 py-3 font-semibold text-(--ros-text-secondary)">{{ t('orders.status') }}</th>
                            <th class="px-4 py-3 text-end font-semibold text-(--ros-text-secondary)">{{ t('common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-(--ros-border) dark:divide-slate-800">
                        <tr v-for="ord in orders" :key="ord.id" class="hover:bg-slate-50/70 dark:hover:bg-slate-800/30">
                            <td class="px-4 py-3 font-mono font-bold">{{ ord.order_number }}</td>
                            <td class="px-4 py-3">
                                <p class="font-semibold">{{ ord.customer_name }}</p>
                                <p class="text-[11px] text-(--ros-text-secondary)">{{ t(`orders.type_${ord.order_type}`) }}</p>
                            </td>
                            <td class="px-4 py-3">{{ ord.table_label_snapshot || '—' }}</td>
                            <td class="px-4 py-3 font-bold">{{ formatPrice(ord.total_minor, ord.currency_code) }}</td>
                            <td class="px-4 py-3">
                                <span
                                    class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                                    :class="[semanticFor(ord.status).bgClass, semanticFor(ord.status).textClass, semanticFor(ord.status).borderClass]"
                                >
                                    <component :is="iconFor(ord.status)" class="h-3 w-3" />
                                    {{ t(`orders.status_${ord.status}`) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-end">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg border border-(--ros-border) px-2.5 py-1.5 text-xs font-semibold hover:bg-slate-100 dark:border-slate-700"
                                    @click="openDetails(ord)"
                                >
                                    <Eye class="h-3.5 w-3.5" /> {{ t('admin.actions.details') }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <!-- ORDER DETAILS MODAL -->
        <div v-if="selectedOrder" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4" role="dialog" aria-modal="true">
            <div class="max-h-[90vh] w-full max-w-2xl overflow-y-auto rounded-2xl border border-(--ros-border) bg-white p-6 shadow-2xl dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-start justify-between border-b border-(--ros-border) pb-3 dark:border-slate-800">
                    <div>
                        <h2 class="font-mono text-lg font-bold">{{ selectedOrder.order_number }}</h2>
                        <p class="text-xs text-(--ros-text-secondary)">
                            {{ selectedOrder.customer_name }} · {{ selectedOrder.customer_phone || '—' }} · {{ selectedOrder.table_label_snapshot || t(`orders.type_${selectedOrder.order_type}`) }}
                        </p>
                    </div>
                    <button type="button" @click="selectedOrder = null"><X class="h-5 w-5 text-slate-400" /></button>
                </div>

                <div class="mt-4 space-y-2">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-(--ros-text-secondary)">{{ t('orders.items_heading') }}</h3>
                    <div
                        v-for="item in selectedOrder.items"
                        :key="item.id"
                        class="flex items-start justify-between rounded-xl border border-(--ros-border) p-3 text-xs dark:border-slate-800"
                    >
                        <div>
                            <p class="font-bold">{{ item.quantity }}x {{ pickLocalized(item.product_name_snapshot) }}</p>
                            <p v-if="item.variation_name_snapshot" class="text-(--ros-text-secondary)">
                                {{ pickLocalized(item.variation_name_snapshot) }}
                            </p>
                            <p v-if="item.extras_snapshot?.length" class="text-(--ros-text-secondary)">
                                + {{ item.extras_snapshot.map((e) => `${pickLocalized(e.name)} x${e.quantity}`).join(', ') }}
                            </p>
                            <p v-if="item.notes" class="italic text-(--ros-text-secondary)">"{{ item.notes }}"</p>
                        </div>
                        <span class="font-bold">{{ formatPrice(item.line_total_minor, selectedOrder.currency_code) }}</span>
                    </div>
                </div>

                <div class="mt-4 grid grid-cols-2 gap-2 rounded-xl border border-(--ros-border) bg-slate-50 p-3 text-xs dark:border-slate-800 dark:bg-slate-800/40">
                    <div>{{ t('ordering.subtotal') }}: <strong>{{ formatPrice(selectedOrder.subtotal_minor, selectedOrder.currency_code) }}</strong></div>
                    <div>{{ t('ordering.discount') }}: <strong>-{{ formatPrice(selectedOrder.discount_minor, selectedOrder.currency_code) }}</strong></div>
                    <div>{{ t('ordering.tax') }}: <strong>{{ formatPrice(selectedOrder.tax_minor, selectedOrder.currency_code) }}</strong></div>
                    <div>{{ t('ordering.total') }}: <strong class="text-(--ros-primary)">{{ formatPrice(selectedOrder.total_minor, selectedOrder.currency_code) }}</strong></div>
                </div>

                <!-- VALID SERVER LIFECYCLE TRANSITIONS -->
                <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-(--ros-border) pt-4 dark:border-slate-800">
                    <button
                        v-if="selectedOrder.status === 'pending'"
                        type="button"
                        class="rounded-xl bg-cyan-600 px-3.5 py-2 text-xs font-semibold text-white"
                        @click="transitionOrder(selectedOrder, 'accepted')"
                    >
                        {{ t('orders.action_accept') }}
                    </button>
                    <button
                        v-if="selectedOrder.status === 'accepted'"
                        type="button"
                        class="rounded-xl bg-amber-500 px-3.5 py-2 text-xs font-semibold text-white"
                        @click="transitionOrder(selectedOrder, 'preparing')"
                    >
                        {{ t('orders.action_prepare') }}
                    </button>
                    <button
                        v-if="selectedOrder.status === 'accepted' || selectedOrder.status === 'preparing'"
                        type="button"
                        class="rounded-xl bg-emerald-600 px-3.5 py-2 text-xs font-semibold text-white"
                        @click="transitionOrder(selectedOrder, 'ready')"
                    >
                        {{ t('orders.action_ready') }}
                    </button>
                    <button
                        v-if="selectedOrder.status === 'ready'"
                        type="button"
                        class="rounded-xl bg-emerald-700 px-3.5 py-2 text-xs font-semibold text-white"
                        @click="transitionOrder(selectedOrder, 'completed')"
                    >
                        {{ t('orders.action_complete') }}
                    </button>

                    <template v-if="selectedOrder.status === 'pending'">
                        <input
                            v-model="rejectReason"
                            type="text"
                            :placeholder="t('orders.rejection_reason')"
                            class="rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800"
                        />
                        <button
                            type="button"
                            class="rounded-xl bg-red-600 px-3 py-2 text-xs font-semibold text-white"
                            @click="transitionOrder(selectedOrder, 'rejected')"
                        >
                            {{ t('orders.action_reject') }}
                        </button>
                    </template>
                    <button
                        v-if="!['completed', 'rejected', 'cancelled'].includes(selectedOrder.status)"
                        type="button"
                        class="rounded-xl border border-red-500/30 px-3 py-2 text-xs font-semibold text-red-600"
                        @click="transitionOrder(selectedOrder, 'cancelled')"
                    >
                        {{ t('orders.action_cancel') }}
                    </button>
                </div>
            </div>
        </div>
    </RestaurantLayout>
</template>
