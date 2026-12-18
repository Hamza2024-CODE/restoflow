<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { Flame, Layers, SlidersHorizontal } from 'lucide-vue-next';
import type { KitchenStationSummary } from '@/services/kitchenService';
import type { LocaleCode } from '@/types';

const props = defineProps<{
    stations: KitchenStationSummary[];
    selectedStationUuid: string;
    canManageStations: boolean;
    darkMode: boolean;
}>();

const emit = defineEmits<{
    (e: 'select', stationUuid: string): void;
    (e: 'open-manage'): void;
}>();

const { t, locale } = useI18n();

function stationLabel(st: KitchenStationSummary): string {
    const loc = locale.value as LocaleCode;
    return st.name?.[loc] || st.name?.en || st.code;
}
</script>

<template>
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2" role="tablist" :aria-label="t('kds.manage_stations')">
            <button
                type="button"
                role="tab"
                :aria-selected="selectedStationUuid === ''"
                class="inline-flex items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-bold transition"
                :class="
                    selectedStationUuid === ''
                        ? 'border-(--ros-primary) bg-(--ros-primary) text-white'
                        : darkMode
                          ? 'border-slate-700 bg-slate-900 text-slate-300 hover:bg-slate-800'
                          : 'border-(--ros-border) bg-white text-slate-700 hover:bg-slate-100'
                "
                @click="emit('select', '')"
            >
                <Layers class="h-3.5 w-3.5" />
                <span>{{ t('kds.all_stations') }}</span>
            </button>

            <button
                v-for="st in stations.filter((s) => s.is_active)"
                :key="st.uuid"
                type="button"
                role="tab"
                :aria-selected="selectedStationUuid === st.uuid"
                class="inline-flex items-center gap-2 rounded-xl border px-3.5 py-2 text-xs font-bold transition"
                :class="
                    selectedStationUuid === st.uuid
                        ? 'border-(--ros-primary) bg-(--ros-primary) text-white'
                        : darkMode
                          ? 'border-slate-700 bg-slate-900 text-slate-200 hover:bg-slate-800'
                          : 'border-(--ros-border) bg-white text-slate-700 hover:bg-slate-100'
                "
                @click="emit('select', st.uuid)"
            >
                <span class="h-2.5 w-2.5 rounded-full" :style="{ backgroundColor: st.color || '#3B82F6' }" />
                <Flame class="h-3.5 w-3.5 opacity-80" />
                <span>{{ stationLabel(st) }}</span>
            </button>
        </div>

        <button
            v-if="canManageStations"
            type="button"
            class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-semibold transition"
            :class="
                darkMode
                    ? 'border-slate-700 bg-slate-900 text-slate-200 hover:bg-slate-800'
                    : 'border-(--ros-border) bg-white text-slate-700 hover:bg-slate-50'
            "
            @click="emit('open-manage')"
        >
            <SlidersHorizontal class="h-3.5 w-3.5 text-(--ros-primary)" />
            <span>{{ t('kds.manage_stations') }}</span>
        </button>
    </div>
</template>
