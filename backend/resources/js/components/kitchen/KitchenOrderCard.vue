<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import {
    AlertTriangle,
    BellRing,
    CheckCircle2,
    CircleDot,
    Clock,
    Flame,
    Play,
    ShieldAlert,
    ShoppingBag,
    StickyNote,
    Truck,
    UtensilsCrossed,
    XCircle,
} from 'lucide-vue-next';
import KitchenTimer from '@/components/kitchen/KitchenTimer.vue';
import KitchenOrderItem from '@/components/kitchen/KitchenOrderItem.vue';
import type { KitchenOrderTicket } from '@/services/kitchenService';

const props = withDefaults(
    defineProps<{
        ticket: KitchenOrderTicket;
        canOperateOrders: boolean;
        canOperateItems: boolean;
        canReopenItems: boolean;
        canOverrideReady: boolean;
        canCancelOrders: boolean;
        darkMode: boolean;
        compact: boolean;
        serverOffsetMs?: number;
        busyOrderUuid?: string | null;
        busyItemId?: number | null;
    }>(),
    {
        serverOffsetMs: 0,
        busyOrderUuid: null,
        busyItemId: null,
    }
);

const emit = defineEmits<{
    (e: 'confirm-order', uuid: string): void;
    (e: 'start-order', uuid: string): void;
    (e: 'ready-order', uuid: string, overrideIncomplete: boolean): void;
    (e: 'deliver-order', uuid: string): void;
    (e: 'cancel-order', uuid: string): void;
    (e: 'start-item', itemId: number): void;
    (e: 'complete-item', itemId: number): void;
    (e: 'reopen-item', itemId: number): void;
}>();

const { t } = useI18n();

const isOrderBusy = computed(() => props.busyOrderUuid === props.ticket.uuid);

const priorityMeta = computed(() => {
    if (props.ticket.priority === 'urgent') {
        return {
            label: t('kds.priority_urgent'),
            icon: Flame,
            badge: 'border-red-600/50 bg-red-600 text-white',
            border: 'border-red-500/80 ring-1 ring-red-500/40',
        };
    }
    if (props.ticket.priority === 'high') {
        return {
            label: t('kds.priority_high'),
            icon: AlertTriangle,
            badge: 'border-amber-500/50 bg-amber-500 text-slate-950',
            border: 'border-amber-500/70',
        };
    }
    return {
        label: t('kds.priority_normal'),
        icon: CircleDot,
        badge: props.darkMode ? 'border-slate-700 bg-slate-800 text-slate-200' : 'border-slate-200 bg-slate-100 text-slate-700',
        border: props.darkMode ? 'border-slate-800' : 'border-slate-200',
    };
});

const statusMeta = computed(() => {
    switch (props.ticket.column) {
        case 'new':
            return { icon: Clock, label: t('kds.col_new'), cls: 'bg-blue-600/15 text-blue-600 dark:text-blue-300 border-blue-500/35' };
        case 'confirmed':
            return { icon: CheckCircle2, label: t('kds.col_confirmed'), cls: 'bg-cyan-600/15 text-cyan-600 dark:text-cyan-300 border-cyan-500/35' };
        case 'preparing':
            return { icon: Flame, label: t('kds.col_preparing'), cls: 'bg-amber-500/15 text-amber-600 dark:text-amber-300 border-amber-500/35' };
        default:
            return { icon: BellRing, label: t('kds.col_ready'), cls: 'bg-emerald-600/15 text-emerald-600 dark:text-emerald-300 border-emerald-500/35' };
    }
});

const orderTypeLabel = computed(() => {
    if (props.ticket.order_type === 'dine_in') return t('orders.type_dine_in');
    if (props.ticket.order_type === 'pickup') return t('orders.type_pickup');
    return t('orders.type_takeaway');
});

const progressPercent = computed(() => {
    const total = props.ticket.items_progress.total;
    if (!total) return 100;
    return Math.round((props.ticket.items_progress.completed / total) * 100);
});

const createdAtText = computed(() => {
    const parsed = Date.parse(props.ticket.created_at);
    if (Number.isNaN(parsed)) return '';
    return new Date(parsed).toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
});
</script>

<template>
    <article
        class="flex flex-col rounded-2xl border border-s-4 shadow-md transition"
        :class="[
            compact ? 'gap-2.5 p-3' : 'gap-3.5 p-4',
            ticket.priority === 'urgent' || ticket.is_delayed
                ? 'border-s-red-500'
                : ticket.column === 'new'
                  ? 'border-s-blue-500'
                  : ticket.column === 'confirmed'
                    ? 'border-s-cyan-500'
                    : ticket.column === 'preparing'
                      ? 'border-s-amber-500'
                      : 'border-s-emerald-500',
            priorityMeta.border,
            darkMode ? 'bg-slate-950/95 text-slate-100' : 'bg-white text-slate-900',
        ]"
    >
        <!-- Ticket Top Header -->
        <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-mono text-base font-extrabold tracking-tight sm:text-lg">
                        #{{ ticket.order_number }}
                    </span>

                    <span
                        class="inline-flex items-center gap-1 rounded-lg border px-2 py-0.5 text-[11px] font-extrabold uppercase tracking-wide"
                        :class="priorityMeta.badge"
                    >
                        <component :is="priorityMeta.icon" class="h-3.5 w-3.5" />
                        <span>{{ priorityMeta.label }}</span>
                    </span>

                    <span
                        v-if="ticket.is_delayed"
                        class="inline-flex items-center gap-1 rounded-lg border border-red-600/50 bg-red-600/20 px-2 py-0.5 text-[11px] font-extrabold text-red-500 dark:text-red-300"
                    >
                        <AlertTriangle class="h-3.5 w-3.5" />
                        <span>{{ t('kds.delayed_badge') }} (+{{ ticket.delay_minutes }}m)</span>
                    </span>
                </div>

                <div class="mt-1.5 flex flex-wrap items-center gap-2 text-xs font-semibold">
                    <span
                        class="inline-flex items-center gap-1 rounded-lg border px-2 py-0.5"
                        :class="darkMode ? 'border-slate-800 bg-slate-900 text-slate-200' : 'border-slate-200 bg-slate-100 text-slate-800'"
                    >
                        <UtensilsCrossed v-if="ticket.order_type === 'dine_in'" class="h-3.5 w-3.5 text-(--ros-primary)" />
                        <ShoppingBag v-else class="h-3.5 w-3.5 text-cyan-500" />
                        <span v-if="ticket.table_label">
                            {{ t('orders.table') }} {{ ticket.table_label }}
                            <template v-if="ticket.table_zone"> · {{ ticket.table_zone }}</template>
                        </span>
                        <span v-else>{{ orderTypeLabel }}</span>
                    </span>

                    <span class="inline-flex items-center gap-1 rounded-lg border px-2 py-0.5 text-[11px] font-bold" :class="statusMeta.cls">
                        <component :is="statusMeta.icon" class="h-3 w-3" />
                        <span>{{ statusMeta.label }}</span>
                    </span>

                    <span class="opacity-70">{{ ticket.customer_name }}</span>
                    <span v-if="createdAtText" class="font-mono opacity-60">{{ createdAtText }}</span>
                </div>
            </div>
        </div>

        <!-- Server-Anchored Timer -->
        <KitchenTimer
            :received-at="ticket.kitchen_received_at"
            :preparing-at="ticket.preparing_at"
            :ready-at="ticket.ready_at"
            :expected-minutes="ticket.estimated_prep_minutes"
            :server-offset-ms="serverOffsetMs"
            :is-delayed="ticket.is_delayed"
            :delay-minutes="ticket.delay_minutes"
        />

        <!-- Customer / Kitchen Notes -->
        <div
            v-if="ticket.customer_notes || ticket.kitchen_notes"
            class="flex items-start gap-2 rounded-xl border border-amber-500/40 bg-amber-500/10 px-3 py-2 text-xs font-semibold text-amber-700 dark:text-amber-200"
        >
            <StickyNote class="mt-0.5 h-4 w-4 shrink-0" />
            <div class="space-y-0.5">
                <p v-if="ticket.customer_notes">{{ ticket.customer_notes }}</p>
                <p v-if="ticket.kitchen_notes" class="opacity-90">{{ ticket.kitchen_notes }}</p>
            </div>
        </div>

        <!-- Item Completion Progress -->
        <div>
            <div class="mb-1 flex items-center justify-between text-[11px] font-bold opacity-80">
                <span>{{ ticket.items_progress.completed }} / {{ ticket.items_progress.total }} {{ t('kds.items_done') }}</span>
                <span>{{ progressPercent }}%</span>
            </div>
            <div class="h-1.5 w-full overflow-hidden rounded-full" :class="darkMode ? 'bg-slate-800' : 'bg-slate-200'">
                <div
                    class="h-full rounded-full transition-all duration-300"
                    :class="ticket.items_progress.all_completed ? 'bg-emerald-500' : 'bg-(--ros-primary)'"
                    :style="{ width: `${progressPercent}%` }"
                />
            </div>
        </div>

        <!-- Individual Kitchen Items -->
        <div class="space-y-2">
            <KitchenOrderItem
                v-for="item in ticket.items"
                :key="item.id"
                :item="item"
                :can-operate-items="canOperateItems"
                :can-reopen-items="canReopenItems"
                :dark-mode="darkMode"
                :compact="compact"
                :busy="busyItemId === item.id || isOrderBusy"
                :server-offset-ms="serverOffsetMs"
                @start="emit('start-item', $event)"
                @complete="emit('complete-item', $event)"
                @reopen="emit('reopen-item', $event)"
            />
        </div>

        <!-- Touch Workflow Action Footer -->
        <div v-if="canOperateOrders || canCancelOrders" class="mt-1 space-y-2 border-t pt-2.5" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
            <div
                v-if="ticket.column === 'preparing' && !ticket.items_progress.all_completed"
                class="flex items-center gap-1.5 text-[11px] font-semibold text-amber-600 dark:text-amber-300"
            >
                <ShieldAlert class="h-3.5 w-3.5 shrink-0" />
                <span>{{ t('kds.incomplete_items_warning') }}</span>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <template v-if="canOperateOrders && ticket.column === 'new'">
                    <button
                        type="button"
                        :disabled="isOrderBusy"
                        class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-xl bg-cyan-600 px-3 text-sm font-bold text-white transition hover:bg-cyan-500 disabled:opacity-50"
                        @click="emit('confirm-order', ticket.uuid)"
                    >
                        <CheckCircle2 class="h-4 w-4" />
                        <span>{{ t('kds.action_confirm') }}</span>
                    </button>
                    <button
                        type="button"
                        :disabled="isOrderBusy"
                        class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-xl bg-amber-500 px-3 text-sm font-bold text-slate-950 transition hover:bg-amber-400 disabled:opacity-50"
                        @click="emit('start-order', ticket.uuid)"
                    >
                        <Play class="h-4 w-4" />
                        <span>{{ t('kds.action_start') }}</span>
                    </button>
                </template>

                <button
                    v-else-if="canOperateOrders && ticket.column === 'confirmed'"
                    type="button"
                    :disabled="isOrderBusy"
                    class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-xl bg-amber-500 px-3 text-sm font-bold text-slate-950 transition hover:bg-amber-400 disabled:opacity-50"
                    @click="emit('start-order', ticket.uuid)"
                >
                    <Play class="h-4 w-4" />
                    <span>{{ t('kds.action_start') }}</span>
                </button>

                <template v-else-if="canOperateOrders && ticket.column === 'preparing'">
                    <button
                        v-if="ticket.items_progress.all_completed"
                        type="button"
                        :disabled="isOrderBusy"
                        class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-xl bg-emerald-600 px-3 text-sm font-bold text-white transition hover:bg-emerald-500 disabled:opacity-50"
                        @click="emit('ready-order', ticket.uuid, false)"
                    >
                        <BellRing class="h-4 w-4" />
                        <span>{{ t('kds.action_ready') }}</span>
                    </button>

                    <button
                        v-else-if="canOverrideReady"
                        type="button"
                        :disabled="isOrderBusy"
                        class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-xl border border-emerald-500/60 bg-emerald-600/20 px-3 text-sm font-bold text-emerald-700 transition hover:bg-emerald-600 hover:text-white dark:text-emerald-300 disabled:opacity-50"
                        @click="emit('ready-order', ticket.uuid, true)"
                    >
                        <ShieldAlert class="h-4 w-4" />
                        <span>{{ t('kds.action_override_ready') }}</span>
                    </button>

                    <button
                        v-else
                        type="button"
                        disabled
                        class="inline-flex min-h-11 flex-1 cursor-not-allowed items-center justify-center gap-1.5 rounded-xl bg-slate-200 px-3 text-sm font-bold text-slate-500 dark:bg-slate-800 dark:text-slate-400"
                    >
                        <BellRing class="h-4 w-4" />
                        <span>{{ t('kds.action_ready') }}</span>
                    </button>
                </template>

                <button
                    v-else-if="canOperateOrders && ticket.column === 'ready'"
                    type="button"
                    :disabled="isOrderBusy"
                    class="inline-flex min-h-11 flex-1 items-center justify-center gap-1.5 rounded-xl bg-emerald-700 px-3 text-sm font-bold text-white transition hover:bg-emerald-600 disabled:opacity-50"
                    @click="emit('deliver-order', ticket.uuid)"
                >
                    <Truck class="h-4 w-4" />
                    <span>{{ t('kds.action_deliver') }}</span>
                </button>

                <button
                    v-if="canCancelOrders && ticket.column !== 'ready'"
                    type="button"
                    :disabled="isOrderBusy"
                    :title="t('orders.action_cancel')"
                    :aria-label="t('orders.action_cancel')"
                    class="inline-flex min-h-11 items-center justify-center rounded-xl border border-red-500/40 bg-red-600/10 px-3 text-red-500 transition hover:bg-red-600 hover:text-white disabled:opacity-50"
                    @click="emit('cancel-order', ticket.uuid)"
                >
                    <XCircle class="h-4 w-4" />
                </button>
            </div>
        </div>
    </article>
</template>
