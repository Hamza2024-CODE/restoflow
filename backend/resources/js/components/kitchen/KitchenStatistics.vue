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
    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 lg:grid-cols-6">
        <div
            class="flex items-center justify-between rounded-xl border px-3.5 py-2.5"
            :class="darkMode ? 'border-slate-800 bg-slate-900 text-slate-100' : 'border-(--ros-border) bg-white text-slate-900'"
        >
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wide opacity-70">{{ t('kds.stat_active') }}</p>
                <p class="text-xl font-bold">{{ statistics.active_total }}</p>
            </div>
            <Clock class="h-5 w-5 text-blue-500" />
        </div>

        <div
            class="flex items-center justify-between rounded-xl border px-3.5 py-2.5"
            :class="darkMode ? 'border-slate-800 bg-slate-900 text-slate-100' : 'border-(--ros-border) bg-white text-slate-900'"
        >
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wide opacity-70">{{ t('kds.col_new') }}</p>
                <p class="text-xl font-bold text-blue-500">{{ statistics.new_count }}</p>
            </div>
            <Sparkles class="h-5 w-5 text-blue-500" />
        </div>

        <div
            class="flex items-center justify-between rounded-xl border px-3.5 py-2.5"
            :class="darkMode ? 'border-slate-800 bg-slate-900 text-slate-100' : 'border-(--ros-border) bg-white text-slate-900'"
        >
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wide opacity-70">{{ t('kds.col_preparing') }}</p>
                <p class="text-xl font-bold text-amber-500">{{ statistics.preparing_count }}</p>
            </div>
            <Flame class="h-5 w-5 text-amber-500" />
        </div>

        <div
            class="flex items-center justify-between rounded-xl border px-3.5 py-2.5"
            :class="darkMode ? 'border-slate-800 bg-slate-900 text-slate-100' : 'border-(--ros-border) bg-white text-slate-900'"
        >
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wide opacity-70">{{ t('kds.col_ready') }}</p>
                <p class="text-xl font-bold text-emerald-500">{{ statistics.ready_count }}</p>
            </div>
            <BellRing class="h-5 w-5 text-emerald-500" />
        </div>

        <div
            class="flex items-center justify-between rounded-xl border px-3.5 py-2.5"
            :class="
                statistics.delayed_count > 0
                    ? 'border-red-600/50 bg-red-600/15 text-red-500 dark:text-red-300'
                    : darkMode
                      ? 'border-slate-800 bg-slate-900 text-slate-100'
                      : 'border-(--ros-border) bg-white text-slate-900'
            "
        >
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wide opacity-70">{{ t('kds.stat_delayed') }}</p>
                <p class="text-xl font-bold">{{ statistics.delayed_count }}</p>
            </div>
            <AlertTriangle class="h-5 w-5 text-red-500" />
        </div>

        <div
            class="flex items-center justify-between rounded-xl border px-3.5 py-2.5"
            :class="darkMode ? 'border-slate-800 bg-slate-900 text-slate-100' : 'border-(--ros-border) bg-white text-slate-900'"
        >
            <div>
                <p class="text-[11px] font-semibold uppercase tracking-wide opacity-70">{{ t('kds.stat_avg_prep') }}</p>
                <p class="text-xl font-bold font-mono">{{ Math.round((avgPrepSeconds || 0) / 60) }}m</p>
            </div>
            <Timer class="h-5 w-5 text-cyan-500" />
        </div>
    </div>
</template>
