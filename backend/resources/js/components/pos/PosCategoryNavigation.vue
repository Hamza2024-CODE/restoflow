<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { Layers } from 'lucide-vue-next';
import type { LocaleCode, LocalizedText } from '@/types';

defineProps<{
    categories: Array<{ id: number; name: LocalizedText; sort_order?: number }>;
    selectedCategoryId: number | null;
    darkMode: boolean;
}>();

const emit = defineEmits<{
    (e: 'select', categoryId: number | null): void;
}>();

const { t, locale } = useI18n();

function pickName(map: LocalizedText | undefined): string {
    if (!map) return '';
    const loc = locale.value as LocaleCode;
    return map[loc] || map.en || map.fr || map.ar || '';
}
</script>

<template>
    <nav class="flex flex-wrap items-center gap-2" :aria-label="t('pos.all_categories')">
        <button
            type="button"
            class="inline-flex min-h-10 items-center gap-1.5 rounded-xl border px-3.5 text-xs font-bold transition"
            :class="
                selectedCategoryId === null
                    ? 'border-(--ros-primary) bg-(--ros-primary) text-white'
                    : darkMode
                      ? 'border-slate-700 bg-slate-900 text-slate-200 hover:bg-slate-800'
                      : 'border-(--ros-border) bg-white text-slate-700 hover:bg-slate-50'
            "
            @click="emit('select', null)"
        >
            <Layers class="h-3.5 w-3.5" />
            <span>{{ t('pos.all_categories') }}</span>
        </button>

        <button
            v-for="cat in categories"
            :key="cat.id"
            type="button"
            class="inline-flex min-h-10 items-center rounded-xl border px-3.5 text-xs font-bold transition"
            :class="
                selectedCategoryId === cat.id
                    ? 'border-(--ros-primary) bg-(--ros-primary) text-white'
                    : darkMode
                      ? 'border-slate-700 bg-slate-900 text-slate-200 hover:bg-slate-800'
                      : 'border-(--ros-border) bg-white text-slate-700 hover:bg-slate-50'
            "
            @click="emit('select', cat.id)"
        >
            {{ pickName(cat.name) }}
        </button>
    </nav>
</template>
