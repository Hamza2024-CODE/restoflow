<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { AlertTriangle, BellRing, Clock, Flame, Sparkles, Timer } from 'lucide-vue-next';

defineProps<{
    statistics: {
        active_total: number;
        new_count: number;
        confirmed_count: number;
        preparing_count: number;
        ready_count: number;
        delayed_count: number;
        urgent_count: number;
    };
    avgPrepSeconds?: number;
    darkMode: boolean;
}>();

const { t } = useI18n();
</script>

<template>
    <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-3 lg:grid-cols-6">
        <div
            class="flex items-center justify-between rounded-2xl border px-4 py-3 shadow-xs transition"
            :class="darkMode ? 'border-white/10 bg-slate-900/90 text-slate-100' : 'border-(--ros-border) bg-white text-slate-900'"
        >
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wide opacity-70">{{ t('kds.stat_active') }}</p>
                <p class="mt-0.5 text-2xl font-extrabold tabular-nums">{{ statistics.active_total }}</p>
            </div>
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-blue-500/15 text-blue-500">
                <Clock class="h-4.5 w-4.5" />
            </span>
        </div>

        <div
            class="flex items-center justify-between rounded-2xl border px-4 py-3 shadow-xs transition"
            :class="darkMode ? 'border-white/10 bg-slate-900/90 text-slate-100' : 'border-(--ros-border) bg-white text-slate-900'"
        >
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wide opacity-70">{{ t('kds.col_new') }}</p>
                <p class="mt-0.5 text-2xl font-extrabold tabular-nums text-blue-500">{{ statistics.new_count }}</p>
            </div>
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-blue-500/15 text-blue-500">
                <Sparkles class="h-4.5 w-4.5" />
            </span>
        </div>

        <div
            class="flex items-center justify-between rounded-2xl border px-4 py-3 shadow-xs transition"
            :class="darkMode ? 'border-white/10 bg-slate-900/90 text-slate-100' : 'border-(--ros-border) bg-white text-slate-900'"
        >
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wide opacity-70">{{ t('kds.col_preparing') }}</p>
                <p class="mt-0.5 text-2xl font-extrabold tabular-nums text-amber-500">{{ statistics.preparing_count }}</p>
            </div>
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-amber-500/15 text-amber-500">
                <Flame class="h-4.5 w-4.5" />
            </span>
        </div>

        <div
            class="flex items-center justify-between rounded-2xl border px-4 py-3 shadow-xs transition"
            :class="darkMode ? 'border-white/10 bg-slate-900/90 text-slate-100' : 'border-(--ros-border) bg-white text-slate-900'"
        >
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wide opacity-70">{{ t('kds.col_ready') }}</p>
                <p class="mt-0.5 text-2xl font-extrabold tabular-nums text-emerald-500">{{ statistics.ready_count }}</p>
            </div>
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-emerald-500/15 text-emerald-500">
                <BellRing class="h-4.5 w-4.5" />
            </span>
        </div>

        <div
            class="flex items-center justify-between rounded-2xl border px-4 py-3 shadow-xs transition"
            :class="
                statistics.delayed_count > 0
                    ? 'border-red-500/60 bg-red-600/15 text-red-500 dark:text-red-300'
                    : darkMode
                      ? 'border-white/10 bg-slate-900/90 text-slate-100'
                      : 'border-(--ros-border) bg-white text-slate-900'
            "
        >
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wide opacity-70">{{ t('kds.stat_delayed') }}</p>
                <p class="mt-0.5 text-2xl font-extrabold tabular-nums">{{ statistics.delayed_count }}</p>
            </div>
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-red-500/15 text-red-500">
                <AlertTriangle class="h-4.5 w-4.5" />
            </span>
        </div>

        <div
            class="flex items-center justify-between rounded-2xl border px-4 py-3 shadow-xs transition"
            :class="darkMode ? 'border-white/10 bg-slate-900/90 text-slate-100' : 'border-(--ros-border) bg-white text-slate-900'"
        >
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wide opacity-70">{{ t('kds.stat_avg_prep') }}</p>
                <p class="mt-0.5 text-2xl font-extrabold font-mono tabular-nums">{{ Math.round((avgPrepSeconds || 0) / 60) }}m</p>
            </div>
            <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-cyan-500/15 text-cyan-500">
                <Timer class="h-4.5 w-4.5" />
            </span>
        </div>
    </div>
</template>
