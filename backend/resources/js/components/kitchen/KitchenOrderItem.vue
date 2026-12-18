<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Check, CheckCircle2, Clock, Flame, MessageSquareText, Play, RotateCcw } from 'lucide-vue-next';
import type { KitchenTicketItem } from '@/services/kitchenService';
import type { LocaleCode, LocalizedText } from '@/types';

const props = withDefaults(
    defineProps<{
        item: KitchenTicketItem;
        canOperateItems: boolean;
        canReopenItems: boolean;
        darkMode: boolean;
        compact: boolean;
        busy?: boolean;
        serverOffsetMs?: number;
    }>(),
    {
        busy: false,
        serverOffsetMs: 0,
    }
);

const emit = defineEmits<{
    (e: 'start', itemId: number): void;
    (e: 'complete', itemId: number): void;
    (e: 'reopen', itemId: number): void;
}>();

const { t, locale } = useI18n();
const nowMs = ref(Date.now());
let timer: number | null = null;

onMounted(() => {
    timer = window.setInterval(() => {
        nowMs.value = Date.now();
    }, 1000);
});

onBeforeUnmount(() => {
    if (timer !== null) window.clearInterval(timer);
});

function pickText(map: LocalizedText | null | undefined): string {
    if (!map) return '';
    const loc = locale.value as LocaleCode;
    return map[loc] || map.en || map.fr || map.ar || '';
}

function formatSecs(total: number): string {
    const safe = Math.max(0, Math.floor(total));
    const m = Math.floor(safe / 60);
    const s = safe % 60;
    return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
}

const liveDurationLabel = computed(() => {
    if (props.item.kitchen_status === 'completed' && props.item.prep_duration_seconds !== null) {
        return formatSecs(props.item.prep_duration_seconds);
    }
    if (props.item.kitchen_status === 'preparing' && props.item.started_at) {
        const started = Date.parse(props.item.started_at);
        if (!Number.isNaN(started)) {
            return formatSecs((nowMs.value + props.serverOffsetMs - started) / 1000);
        }
    }
    return null;
});

const statusStyle = computed(() => {
    if (props.item.kitchen_status === 'completed') {
        return {
            icon: CheckCircle2,
            label: t('kds.item_completed'),
            classes: 'border-emerald-500/40 bg-emerald-500/15 text-emerald-600 dark:text-emerald-300',
        };
    }
    if (props.item.kitchen_status === 'preparing') {
        return {
            icon: Flame,
            label: t('kds.item_preparing'),
            classes: 'border-amber-500/40 bg-amber-500/15 text-amber-600 dark:text-amber-300',
        };
    }
    return {
        icon: Clock,
        label: t('kds.item_pending'),
        classes: 'border-blue-500/35 bg-blue-500/10 text-blue-600 dark:text-blue-300',
    };
});
</script>

<template>
    <div
        class="rounded-xl border transition"
        :class="[
            compact ? 'p-2.5' : 'p-3',
            item.kitchen_status === 'completed'
                ? darkMode
                    ? 'border-emerald-900/60 bg-emerald-950/25 opacity-80'
                    : 'border-emerald-200 bg-emerald-50/60 opacity-85'
                : darkMode
                  ? 'border-slate-800 bg-slate-900/80'
                  : 'border-slate-200 bg-slate-50/70',
        ]"
    >
        <div class="flex items-start justify-between gap-2">
            <div class="min-w-0 flex-1">
                <div class="flex flex-wrap items-center gap-2">
                    <span
                        class="inline-flex min-w-7 items-center justify-center rounded-lg px-2 py-0.5 text-sm font-extrabold"
                        :class="darkMode ? 'bg-slate-800 text-white' : 'bg-slate-900 text-white'"
                    >
                        {{ item.quantity }}x
                    </span>
                    <span
                        class="text-sm font-bold leading-snug"
                        :class="[
                            item.kitchen_status === 'completed' ? 'line-through opacity-75' : '',
                            darkMode ? 'text-white' : 'text-slate-900',
                        ]"
                    >
                        {{ pickText(item.product_name) }}
                    </span>
                </div>

                <p v-if="item.variation_name" class="mt-1 text-xs font-medium opacity-75">
                    {{ pickText(item.variation_name) }}
                </p>

                <ul v-if="item.extras?.length" class="mt-1 flex flex-wrap gap-1.5">
                    <li
                        v-for="(extra, idx) in item.extras"
                        :key="extra.id ?? idx"
                        class="rounded-md px-2 py-0.5 text-[11px] font-semibold"
                        :class="darkMode ? 'bg-slate-800 text-slate-300' : 'bg-white text-slate-700 border border-slate-200'"
                    >
                        + {{ pickText(extra.name) }} x{{ extra.quantity }}
                    </li>
                </ul>

                <div
                    v-if="item.notes"
                    class="mt-1.5 flex items-start gap-1.5 rounded-lg border border-amber-500/35 bg-amber-500/10 px-2.5 py-1.5 text-xs font-semibold text-amber-700 dark:text-amber-300"
                >
                    <MessageSquareText class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                    <span>{{ item.notes }}</span>
                </div>

                <div class="mt-2 flex flex-wrap items-center gap-2 text-[11px]">
                    <span
                        class="inline-flex items-center gap-1 rounded-md border px-2 py-0.5 font-semibold"
                        :class="darkMode ? 'border-slate-700 bg-slate-800/80 text-slate-200' : 'border-slate-200 bg-white text-slate-700'"
                    >
                        <span class="h-2 w-2 rounded-full" :style="{ backgroundColor: item.station.color || '#3B82F6' }" />
                        <span>{{ pickText(item.station.name) || item.station.code }}</span>
                    </span>

                    <span class="inline-flex items-center gap-1 rounded-md border px-2 py-0.5 font-bold" :class="statusStyle.classes">
                        <component :is="statusStyle.icon" class="h-3 w-3 shrink-0" />
                        <span>{{ statusStyle.label }}</span>
                    </span>

                    <span v-if="liveDurationLabel" class="font-mono font-semibold opacity-75">
                        {{ liveDurationLabel }}
                    </span>
                </div>
            </div>

            <div class="flex shrink-0 flex-col gap-1.5">
                <template v-if="canOperateItems && item.requires_kitchen && item.kitchen_status === 'pending'">
                    <button
                        type="button"
                        :disabled="busy"
                        class="inline-flex min-h-9 items-center justify-center gap-1 rounded-lg bg-amber-500 px-2.5 text-xs font-bold text-slate-950 transition hover:bg-amber-400 disabled:opacity-50"
                        @click="emit('start', item.id)"
                    >
                        <Play class="h-3.5 w-3.5" />
                        <span>{{ t('kds.item_start') }}</span>
                    </button>
                    <button
                        type="button"
                        :disabled="busy"
                        class="inline-flex min-h-9 items-center justify-center gap-1 rounded-lg bg-emerald-600 px-2.5 text-xs font-bold text-white transition hover:bg-emerald-500 disabled:opacity-50"
                        @click="emit('complete', item.id)"
                    >
                        <Check class="h-3.5 w-3.5" />
                        <span>{{ t('kds.item_complete') }}</span>
                    </button>
                </template>

                <button
                    v-else-if="canOperateItems && item.requires_kitchen && item.kitchen_status === 'preparing'"
                    type="button"
                    :disabled="busy"
                    class="inline-flex min-h-10 items-center justify-center gap-1 rounded-lg bg-emerald-600 px-3 text-xs font-bold text-white transition hover:bg-emerald-500 disabled:opacity-50"
                    @click="emit('complete', item.id)"
                >
                    <CheckCircle2 class="h-4 w-4" />
                    <span>{{ t('kds.item_complete') }}</span>
                </button>

                <button
                    v-else-if="canReopenItems && item.kitchen_status === 'completed'"
                    type="button"
                    :disabled="busy"
                    class="inline-flex min-h-9 items-center justify-center gap-1 rounded-lg border px-2.5 text-xs font-semibold transition disabled:opacity-50"
                    :class="darkMode ? 'border-slate-700 bg-slate-800 text-slate-200 hover:bg-slate-700' : 'border-slate-300 bg-white text-slate-700 hover:bg-slate-100'"
                    @click="emit('reopen', item.id)"
                >
                    <RotateCcw class="h-3.5 w-3.5" />
                    <span>{{ t('kds.item_reopen') }}</span>
                </button>
            </div>
        </div>
    </div>
</template>
