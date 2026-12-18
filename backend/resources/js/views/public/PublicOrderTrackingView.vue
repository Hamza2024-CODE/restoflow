<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import {
    AlertTriangle,
    ArrowLeft,
    BellRing,
    CheckCircle2,
    Clock,
    Flame,
    PackageCheck,
    RefreshCw,
    XCircle,
} from 'lucide-vue-next';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { ORDER_STATUS_SEMANTICS } from '@/theme/colors';
import { api } from '@/services/api';
import type { LocalizedText, PublicTrackedOrder } from '@/types';

const route = useRoute();
const { t, locale } = useI18n();

const order = ref<PublicTrackedOrder | null>(null);
const loading = ref(true);
const notFound = ref(false);
const cancelling = ref(false);
const error = ref<string | null>(null);
let timerId: number | null = null;

function pickLocalized(map: LocalizedText | null | undefined, fallback = ''): string {
    if (!map) return fallback;
    return map[locale.value] || map.en || map.fr || map.ar || fallback;
}

function formatPrice(minor: number): string {
    if (!order.value) return '';
    const unit = order.value.currency_minor_unit ?? 2;
    const divisor = Math.pow(10, unit);
    const major = minor / divisor;
    return `${major.toFixed(unit)} ${order.value.currency_code}`;
}

const statusSemantic = computed(() => {
    const status = order.value?.status;
    if (status === 'pending') return ORDER_STATUS_SEMANTICS.pending;
    if (status === 'accepted') return ORDER_STATUS_SEMANTICS.confirmed;
    if (status === 'preparing') return ORDER_STATUS_SEMANTICS.preparing;
    if (status === 'ready') return ORDER_STATUS_SEMANTICS.ready;
    if (status === 'completed') return ORDER_STATUS_SEMANTICS.delivered;
    if (status === 'rejected' || status === 'cancelled') return ORDER_STATUS_SEMANTICS.cancelled;
    return ORDER_STATUS_SEMANTICS.new;
});

function statusIcon(status: string) {
    if (status === 'pending') return Clock;
    if (status === 'accepted') return CheckCircle2;
    if (status === 'preparing') return Flame;
    if (status === 'ready') return BellRing;
    if (status === 'completed') return PackageCheck;
    return XCircle;
}

async function fetchTracking(silent = false): Promise<void> {
    if (!silent) loading.value = true;
    notFound.value = false;
    const token = String(route.params.trackingToken || '');

    try {
        const res = await api.get(`/public/orders/track/${encodeURIComponent(token)}`);
        order.value = res.data.data;
        error.value = null;
    } catch {
        if (!silent) {
            order.value = null;
            notFound.value = true;
        }
    } finally {
        loading.value = false;
    }
}

async function cancelPendingOrder(): Promise<void> {
    if (!order.value || !order.value.can_customer_cancel || cancelling.value) return;
    cancelling.value = true;
    error.value = null;
    try {
        const res = await api.post(`/public/orders/track/${encodeURIComponent(order.value.tracking_token)}/cancel`, {});
        order.value = res.data.data;
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to cancel order.';
    } finally {
        cancelling.value = false;
    }
}

onMounted(() => {
    fetchTracking();
    timerId = window.setInterval(() => fetchTracking(true), 8000);
});

onBeforeUnmount(() => {
    if (timerId !== null) window.clearInterval(timerId);
});
</script>

<template>
    <div class="min-h-screen bg-(--ros-bg-light) text-(--ros-text-primary)">
        <header class="border-b border-(--ros-border) bg-white px-4 py-3 sm:px-6">
            <div class="mx-auto flex max-w-3xl items-center justify-between">
                <RouterLink
                    :to="order?.restaurant ? `/m/${order.restaurant.slug}` : '/'"
                    class="inline-flex items-center gap-1.5 text-xs font-semibold text-(--ros-text-secondary) hover:text-(--ros-text-primary)"
                >
                    <ArrowLeft class="h-4 w-4 rtl:rotate-180" />
                    {{ order?.restaurant ? t('ordering.browse_menu') : t('public_menu.back_home') }}
                </RouterLink>
                <LocaleSwitcher />
            </div>
        </header>

        <div v-if="loading" class="mx-auto max-w-3xl px-4 py-6 sm:px-6">
            <SkeletonLoader variant="detail" />
        </div>

        <div v-else-if="notFound || !order" class="mx-auto max-w-md px-4 py-16 text-center">
            <AlertTriangle class="mx-auto h-10 w-10 text-red-500" />
            <p class="mt-3 text-base font-bold">{{ t('ordering.tracking_not_found') }}</p>
        </div>

        <main v-else class="mx-auto max-w-3xl space-y-5 px-4 py-6 sm:px-6">
            <div class="rounded-2xl border border-(--ros-border) bg-white p-6 shadow-2xs">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p class="text-xs font-semibold uppercase tracking-wider text-(--ros-text-secondary)">
                            {{ order.restaurant?.name }}
                        </p>
                        <h1 class="mt-1 text-2xl font-bold">{{ order.order_number }}</h1>
                        <p v-if="order.table_label" class="mt-1 text-xs font-medium text-(--ros-text-secondary)">
                            {{ order.table_label }}
                        </p>
                    </div>

                    <div class="flex flex-col items-end gap-2">
                        <span
                            class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 text-xs font-bold"
                            :class="[statusSemantic.bgClass, statusSemantic.textClass, statusSemantic.borderClass]"
                        >
                            <component :is="statusIcon(order.status)" class="h-4 w-4" />
                            {{ t(`orders.status_${order.status}`) }}
                        </span>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 text-xs font-semibold text-(--ros-primary) hover:underline"
                            @click="fetchTracking()"
                        >
                            <RefreshCw class="h-3.5 w-3.5" /> {{ t('ordering.tracking_refresh') }}
                        </button>
                    </div>
                </div>

                <div
                    v-if="order.rejection_reason"
                    class="mt-4 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-2.5 text-xs text-red-700"
                >
                    {{ order.rejection_reason }}
                </div>

                <div
                    v-if="error"
                    class="mt-4 rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-2.5 text-xs text-red-700"
                >
                    {{ error }}
                </div>

                <div v-if="order.can_customer_cancel" class="mt-4">
                    <button
                        type="button"
                        :disabled="cancelling"
                        class="rounded-xl border border-red-500/40 bg-red-500/10 px-4 py-2 text-xs font-semibold text-red-700 hover:bg-red-500/20 disabled:opacity-50"
                        @click="cancelPendingOrder"
                    >
                        {{ t('ordering.cancel_pending') }}
                    </button>
                </div>
            </div>

            <!-- TIMELINE -->
            <section class="rounded-2xl border border-(--ros-border) bg-white p-6">
                <h2 class="mb-4 text-sm font-bold uppercase tracking-wider text-(--ros-text-secondary)">
                    {{ t('orders.timeline') }}
                </h2>
                <ol class="space-y-3">
                    <li
                        v-for="(step, idx) in order.status_history"
                        :key="idx"
                        class="flex items-start justify-between gap-3 border-b border-(--ros-border) pb-3 last:border-b-0 last:pb-0 text-xs"
                    >
                        <div class="flex items-center gap-2.5">
                            <component :is="statusIcon(step.to_status)" class="h-4 w-4 text-(--ros-primary)" />
                            <div>
                                <p class="font-bold">{{ t(`orders.status_${step.to_status}`) }}</p>
                                <p v-if="step.note" class="text-(--ros-text-secondary)">{{ step.note }}</p>
                            </div>
                        </div>
                        <span class="font-mono text-[11px] text-(--ros-text-secondary)">
                            {{ step.changed_at ? new Date(step.changed_at).toLocaleTimeString() : '' }}
                        </span>
                    </li>
                </ol>
            </section>

            <!-- ORDER SUMMARY -->
            <section class="rounded-2xl border border-(--ros-border) bg-white p-6">
                <h2 class="mb-4 text-sm font-bold uppercase tracking-wider text-(--ros-text-secondary)">
                    {{ t('orders.items_heading') }}
                </h2>
                <div class="space-y-3">
                    <div
                        v-for="(item, idx) in order.items"
                        :key="idx"
                        class="flex items-start justify-between gap-4 border-b border-(--ros-border) pb-3 last:border-b-0 last:pb-0 text-sm"
                    >
                        <div>
                            <p class="font-bold">
                                {{ item.quantity }}x {{ pickLocalized(item.product_name) }}
                            </p>
                            <p v-if="item.variation_name" class="text-xs text-(--ros-text-secondary)">
                                {{ pickLocalized(item.variation_name) }}
                            </p>
                            <p v-if="item.extras.length" class="text-xs text-(--ros-text-secondary)">
                                + {{ item.extras.map((e) => `${pickLocalized(e.name)} x${e.quantity}`).join(', ') }}
                            </p>
                        </div>
                        <span class="font-semibold">{{ formatPrice(item.line_total_minor) }}</span>
                    </div>
                </div>

                <div class="mt-4 space-y-1.5 border-t border-(--ros-border) pt-4 text-xs">
                    <div class="flex justify-between">
                        <span class="text-(--ros-text-secondary)">{{ t('ordering.subtotal') }}</span>
                        <span>{{ formatPrice(order.subtotal_minor) }}</span>
                    </div>
                    <div v-if="order.discount_minor > 0" class="flex justify-between text-emerald-700">
                        <span>{{ t('ordering.discount') }}</span>
                        <span>-{{ formatPrice(order.discount_minor) }}</span>
                    </div>
                    <div v-if="order.tax_minor > 0" class="flex justify-between text-(--ros-text-secondary)">
                        <span>{{ t('ordering.tax') }}</span>
                        <span>{{ formatPrice(order.tax_minor) }}</span>
                    </div>
                    <div v-if="order.service_charge_minor > 0" class="flex justify-between text-(--ros-text-secondary)">
                        <span>{{ t('ordering.service_charge') }}</span>
                        <span>{{ formatPrice(order.service_charge_minor) }}</span>
                    </div>
                    <div class="flex justify-between pt-2 text-base font-bold">
                        <span>{{ t('ordering.total') }}</span>
                        <span class="text-(--ros-primary)">{{ formatPrice(order.total_minor) }}</span>
                    </div>
                </div>
            </section>
        </main>
    </div>
</template>
