<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { Minus, Plus, Trash2 } from 'lucide-vue-next';
import { formatPosMinor, type PosCartItemDraft } from '@/services/posService';
import type { LocaleCode, LocalizedText } from '@/types';

defineProps<{
    item: PosCartItemDraft;
    currencyCode: string;
    currencyMinorUnit: number;
    darkMode: boolean;
}>();

const emit = defineEmits<{
    (e: 'increment', key: string): void;
    (e: 'decrement', key: string): void;
    (e: 'remove', key: string): void;
    (e: 'update:notes', key: string, notes: string): void;
}>();

const { t, locale } = useI18n();

function pickName(map: LocalizedText | null | undefined): string {
    if (!map) return '';
    const loc = locale.value as LocaleCode;
    return map[loc] || map.en || map.fr || map.ar || '';
}

function lineTotal(item: PosCartItemDraft): number {
    const extrasSum = item.extras.reduce((acc, e) => acc + e.price_minor * e.quantity, 0);
    return (item.unit_price_minor + extrasSum) * item.quantity;
}
</script>

<template>
    <div
        class="rounded-xl border p-3"
        :class="darkMode ? 'border-slate-800 bg-slate-950 text-slate-100' : 'border-slate-200 bg-slate-50 text-slate-900'"
    >
        <div class="flex items-start justify-between gap-2">
            <div class="min-w-0 flex-1">
                <p class="text-sm font-bold leading-snug">{{ pickName(item.product_name) }}</p>
                <p v-if="item.variation_name" class="text-xs opacity-75">{{ pickName(item.variation_name) }}</p>
                <ul v-if="item.extras.length" class="mt-1 flex flex-wrap gap-1">
                    <li
                        v-for="ex in item.extras"
                        :key="ex.extra_id"
                        class="rounded px-1.5 py-0.5 text-[10px] font-semibold"
                        :class="darkMode ? 'bg-slate-800 text-slate-300' : 'bg-white border border-slate-200 text-slate-700'"
                    >
                        + {{ pickName(ex.name) }}
                    </li>
                </ul>
            </div>

            <div class="text-end">
                <p class="font-mono text-sm font-extrabold">
                    {{ formatPosMinor(lineTotal(item), currencyCode, currencyMinorUnit) }}
                </p>
                <button
                    type="button"
                    :aria-label="t('pos.clear_cart')"
                    class="mt-1 inline-flex items-center text-xs text-red-500 hover:underline"
                    @click="emit('remove', item.key)"
                >
                    <Trash2 class="h-3.5 w-3.5" />
                </button>
            </div>
        </div>

        <div class="mt-2.5 flex items-center justify-between gap-2">
            <div class="inline-flex items-center gap-1 rounded-lg border p-0.5" :class="darkMode ? 'border-slate-800 bg-slate-900' : 'border-slate-200 bg-white'">
                <button
                    type="button"
                    class="flex h-8 w-8 items-center justify-center rounded-md hover:bg-slate-500/15"
                    @click="emit('decrement', item.key)"
                >
                    <Minus class="h-3.5 w-3.5" />
                </button>
                <span class="min-w-7 text-center font-mono text-sm font-bold">{{ item.quantity }}</span>
                <button
                    type="button"
                    class="flex h-8 w-8 items-center justify-center rounded-md hover:bg-slate-500/15"
                    @click="emit('increment', item.key)"
                >
                    <Plus class="h-3.5 w-3.5" />
                </button>
            </div>

            <input
                :value="item.notes"
                type="text"
                :placeholder="t('pos.item_notes')"
                class="min-w-0 flex-1 rounded-lg border px-2.5 py-1.5 text-xs outline-none"
                :class="darkMode ? 'border-slate-800 bg-slate-900 text-slate-200' : 'border-slate-200 bg-white text-slate-800'"
                @input="emit('update:notes', item.key, ($event.target as HTMLInputElement).value)"
            />
        </div>
    </div>
</template>
