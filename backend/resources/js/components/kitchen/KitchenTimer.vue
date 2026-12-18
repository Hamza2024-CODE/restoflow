<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { AlertTriangle, Clock } from 'lucide-vue-next';

const props = withDefaults(
    defineProps<{
        receivedAt: string;
        preparingAt: string | null;
        readyAt: string | null;
        expectedMinutes: number;
        serverOffsetMs?: number;
        isDelayed: boolean;
        delayMinutes: number;
    }>(),
    {
        serverOffsetMs: 0,
    }
);

const { t } = useI18n();
const nowMs = ref(Date.now());
let tickId: number | null = null;

onMounted(() => {
    tickId = window.setInterval(() => {
        nowMs.value = Date.now();
    }, 1000);
});

onBeforeUnmount(() => {
    if (tickId !== null) window.clearInterval(tickId);
});

function formatDuration(totalSeconds: number): string {
    const safe = Math.max(0, Math.floor(totalSeconds));
    const mins = Math.floor(safe / 60);
    const secs = safe % 60;
    return `${String(mins).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
}

const elapsedSeconds = computed(() => {
    const startMs = Date.parse(props.receivedAt);
    const endMs = props.readyAt ? Date.parse(props.readyAt) : nowMs.value + props.serverOffsetMs;
    if (Number.isNaN(startMs) || Number.isNaN(endMs)) return 0;
    return Math.max(0, Math.floor((endMs - startMs) / 1000));
});

const prepSeconds = computed(() => {
    if (!props.preparingAt) return 0;
    const startMs = Date.parse(props.preparingAt);
    const endMs = props.readyAt ? Date.parse(props.readyAt) : nowMs.value + props.serverOffsetMs;
    if (Number.isNaN(startMs) || Number.isNaN(endMs)) return 0;
    return Math.max(0, Math.floor((endMs - startMs) / 1000));
});

const liveDelayed = computed(() => props.isDelayed || elapsedSeconds.value > props.expectedMinutes * 60);
</script>

<template>
    <div class="flex flex-wrap items-center gap-2 text-xs font-mono">
        <span
            class="inline-flex items-center gap-1.5 rounded-lg border px-2 py-1 font-bold"
            :class="
                liveDelayed
                    ? 'border-red-600/40 bg-red-600/15 text-red-500 dark:text-red-300'
                    : elapsedSeconds >= expectedMinutes * 42
                      ? 'border-amber-500/40 bg-amber-500/15 text-amber-600 dark:text-amber-300'
                      : 'border-slate-300 bg-slate-100 text-slate-800 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-100'
            "
        >
            <AlertTriangle v-if="liveDelayed" class="h-3.5 w-3.5 shrink-0" />
            <Clock v-else class="h-3.5 w-3.5 shrink-0" />
            <span>{{ formatDuration(elapsedSeconds) }}</span>
            <span class="opacity-70">/ {{ expectedMinutes }}m</span>
        </span>

        <span
            v-if="preparingAt"
            class="inline-flex items-center gap-1 rounded-lg border border-amber-500/30 bg-amber-500/10 px-2 py-1 font-semibold text-amber-700 dark:text-amber-300"
        >
            {{ t('kds.prep_timer') }} {{ formatDuration(prepSeconds) }}
        </span>
    </div>
</template>
