<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { BellRing, CheckCircle2, Clock, Flame, Inbox } from 'lucide-vue-next';
import KitchenOrderCard from '@/components/kitchen/KitchenOrderCard.vue';
import type { KdsColumnKey, KitchenOrderTicket } from '@/services/kitchenService';

const props = withDefaults(
    defineProps<{
        columnKey: KdsColumnKey;
        tickets: KitchenOrderTicket[];
        autoScroll: boolean;
        darkMode: boolean;
        density: 'comfortable' | 'compact';
        canOperateOrders: boolean;
        canOperateItems: boolean;
        canReopenItems: boolean;
        canOverrideReady: boolean;
        canCancelOrders: boolean;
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
const scrollBox = ref<HTMLElement | null>(null);
let scrollTimer: number | null = null;
let scrollDirection = 1;

const headerMeta = computed(() => {
    switch (props.columnKey) {
        case 'new':
            return { title: t('kds.col_new'), icon: Clock, dot: 'bg-blue-500', text: 'text-blue-500', ring: 'border-blue-500/40' };
        case 'confirmed':
            return { title: t('kds.col_confirmed'), icon: CheckCircle2, dot: 'bg-cyan-500', text: 'text-cyan-500', ring: 'border-cyan-500/40' };
        case 'preparing':
            return { title: t('kds.col_preparing'), icon: Flame, dot: 'bg-amber-500', text: 'text-amber-500', ring: 'border-amber-500/40' };
        default:
            return { title: t('kds.col_ready'), icon: BellRing, dot: 'bg-emerald-500', text: 'text-emerald-500', ring: 'border-emerald-500/40' };
    }
});

const oldestMinutes = computed(() => {
    if (!props.tickets.length) return 0;
    const maxSec = Math.max(...props.tickets.map((tk) => tk.elapsed_waiting_seconds || 0));
    return Math.floor(maxSec / 60);
});

function setupAutoScroll(): void {
    if (scrollTimer !== null) {
        window.clearInterval(scrollTimer);
        scrollTimer = null;
    }
    if (!props.autoScroll) return;
    scrollTimer = window.setInterval(() => {
        const el = scrollBox.value;
        if (!el || el.scrollHeight <= el.clientHeight + 4) return;
        if (el.scrollTop + el.clientHeight >= el.scrollHeight - 2) {
            scrollDirection = -1;
        } else if (el.scrollTop <= 2) {
            scrollDirection = 1;
        }
        el.scrollTop += scrollDirection * 2;
    }, 80);
}

watch(() => props.autoScroll, setupAutoScroll);
onMounted(setupAutoScroll);
onBeforeUnmount(() => {
    if (scrollTimer !== null) window.clearInterval(scrollTimer);
});
</script>

<template>
    <section
        class="flex min-h-[26rem] flex-col rounded-2xl border"
        :class="[
            headerMeta.ring,
            darkMode ? 'bg-slate-900/75 text-slate-100' : 'bg-slate-100/80 text-slate-900',
        ]"
    >
        <!-- Column Header -->
        <div
            class="flex items-center justify-between gap-2 border-b px-4 py-3"
            :class="darkMode ? 'border-slate-800' : 'border-slate-200 bg-white/75 rounded-t-2xl'"
        >
            <div class="flex items-center gap-2">
                <span class="h-2.5 w-2.5 rounded-full" :class="headerMeta.dot" />
                <component :is="headerMeta.icon" class="h-4 w-4" :class="headerMeta.text" />
                <h2 class="text-sm font-extrabold uppercase tracking-wide">{{ headerMeta.title }}</h2>
            </div>

            <div class="flex items-center gap-2">
                <span v-if="oldestMinutes > 0" class="font-mono text-xs font-semibold opacity-70">
                    {{ oldestMinutes }}m
                </span>
                <span
                    class="inline-flex min-w-7 items-center justify-center rounded-full px-2 py-0.5 text-xs font-extrabold"
                    :class="darkMode ? 'bg-slate-800 text-white' : 'bg-slate-200 text-slate-900'"
                >
                    {{ tickets.length }}
                </span>
            </div>
        </div>

        <!-- Column Body -->
        <div ref="scrollBox" class="flex-1 space-y-3 overflow-y-auto p-3 max-h-[calc(100vh-19rem)]">
            <div
                v-if="!tickets.length"
                class="flex h-48 flex-col items-center justify-center gap-2 rounded-xl border border-dashed p-6 text-center text-xs font-semibold opacity-65"
                :class="darkMode ? 'border-slate-800 text-slate-400' : 'border-slate-300 text-slate-500'"
            >
                <Inbox class="h-6 w-6" />
                <span>{{ t('kds.empty_column') }}</span>
            </div>

            <KitchenOrderCard
                v-for="ticket in tickets"
                :key="ticket.uuid"
                :ticket="ticket"
                :can-operate-orders="canOperateOrders"
                :can-operate-items="canOperateItems"
                :can-reopen-items="canReopenItems"
                :can-override-ready="canOverrideReady"
                :can-cancel-orders="canCancelOrders"
                :dark-mode="darkMode"
                :compact="density === 'compact'"
                :server-offset-ms="serverOffsetMs"
                :busy-order-uuid="busyOrderUuid"
                :busy-item-id="busyItemId"
                @confirm-order="emit('confirm-order', $event)"
                @start-order="emit('start-order', $event)"
                @ready-order="(uuid, ov) => emit('ready-order', uuid, ov)"
                @deliver-order="emit('deliver-order', $event)"
                @cancel-order="emit('cancel-order', $event)"
                @start-item="emit('start-item', $event)"
                @complete-item="emit('complete-item', $event)"
                @reopen-item="emit('reopen-item', $event)"
            />
        </div>
    </section>
</template>
