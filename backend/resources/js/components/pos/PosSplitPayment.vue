<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { Banknote, CreditCard, Plus, Trash2, Wallet } from 'lucide-vue-next';
import { formatPosMinor, type PosPaymentInput, type PosPaymentMethod } from '@/services/posService';

const props = defineProps<{
    modelValue: PosPaymentInput[];
    totalDueMinor: number;
    currencyCode: string;
    currencyMinorUnit: number;
    darkMode: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:modelValue', val: PosPaymentInput[]): void;
}>();

const { t } = useI18n();

const appliedSum = computed(() =>
    props.modelValue.reduce((sum, p) => sum + Math.max(0, Number(p.amount_minor || 0)), 0)
);

const remainingMinor = computed(() => Math.max(0, props.totalDueMinor - appliedSum.value));

const changeDueMinor = computed(() =>
    props.modelValue.reduce((acc, p) => {
        if (p.method !== 'cash') return acc;
        const tendered = Number(p.received_minor ?? p.amount_minor ?? 0);
        const applied = Number(p.amount_minor ?? 0);
        return acc + Math.max(0, tendered - applied);
    }, 0)
);

function updateLine(index: number, patch: Partial<PosPaymentInput>): void {
    const next = props.modelValue.map((line, i) => (i === index ? { ...line, ...patch } : line));
    emit('update:modelValue', next);
}

function addLine(method: PosPaymentMethod = 'manual_card'): void {
    const fill = remainingMinor.value > 0 ? remainingMinor.value : 0;
    emit('update:modelValue', [
        ...props.modelValue,
        {
            method,
            amount_minor: fill,
            received_minor: method === 'cash' ? fill : undefined,
        },
    ]);
}

function removeLine(index: number): void {
    if (props.modelValue.length <= 1) return;
    emit('update:modelValue', props.modelValue.filter((_, i) => i !== index));
}
</script>

<template>
    <div class="space-y-3">
        <div class="flex items-center justify-between">
            <span class="text-xs font-bold uppercase tracking-wide opacity-75">{{ t('pos.split_payment') }}</span>
            <button
                type="button"
                class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1 text-xs font-bold text-(--ros-primary)"
                :class="darkMode ? 'border-slate-700 bg-slate-800' : 'border-slate-200 bg-slate-50'"
                @click="addLine('manual_card')"
            >
                <Plus class="h-3.5 w-3.5" />
                <span>{{ t('pos.add_split_line') }}</span>
            </button>
        </div>

        <div
            v-for="(line, idx) in modelValue"
            :key="idx"
            class="space-y-2 rounded-xl border p-3"
            :class="darkMode ? 'border-slate-800 bg-slate-950' : 'border-slate-200 bg-slate-50'"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="grid grid-cols-3 gap-1.5 flex-1">
                    <button
                        type="button"
                        class="inline-flex items-center justify-center gap-1 rounded-lg border py-2 text-xs font-bold"
                        :class="line.method === 'cash' ? 'border-(--ros-primary) bg-(--ros-primary) text-white' : darkMode ? 'border-slate-700 bg-slate-900' : 'border-slate-200 bg-white'"
                        @click="updateLine(idx, { method: 'cash', received_minor: line.received_minor ?? line.amount_minor })"
                    >
                        <Banknote class="h-3.5 w-3.5" />
                        <span>{{ t('pos.method_cash') }}</span>
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center justify-center gap-1 rounded-lg border py-2 text-xs font-bold"
                        :class="line.method === 'manual_card' ? 'border-(--ros-primary) bg-(--ros-primary) text-white' : darkMode ? 'border-slate-700 bg-slate-900' : 'border-slate-200 bg-white'"
                        @click="updateLine(idx, { method: 'manual_card', received_minor: undefined })"
                    >
                        <CreditCard class="h-3.5 w-3.5" />
                        <span>{{ t('pos.method_manual_card') }}</span>
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center justify-center gap-1 rounded-lg border py-2 text-xs font-bold"
                        :class="line.method === 'manual_other' ? 'border-(--ros-primary) bg-(--ros-primary) text-white' : darkMode ? 'border-slate-700 bg-slate-900' : 'border-slate-200 bg-white'"
                        @click="updateLine(idx, { method: 'manual_other', received_minor: undefined })"
                    >
                        <Wallet class="h-3.5 w-3.5" />
                        <span>{{ t('pos.method_manual_other') }}</span>
                    </button>
                </div>

                <button
                    v-if="modelValue.length > 1"
                    type="button"
                    class="rounded-lg p-1.5 text-red-500 hover:bg-red-500/10"
                    @click="removeLine(idx)"
                >
                    <Trash2 class="h-4 w-4" />
                </button>
            </div>

            <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                <div>
                    <label class="mb-1 block text-[11px] font-semibold opacity-75">
                        {{ t('pos.paid_amount') }} ({{ currencyCode }} minor)
                    </label>
                    <input
                        :value="line.amount_minor"
                        type="number"
                        min="1"
                        class="w-full rounded-lg border px-2.5 py-2 font-mono text-sm font-bold outline-none"
                        :class="darkMode ? 'border-slate-700 bg-slate-900 text-white' : 'border-slate-300 bg-white text-slate-900'"
                        @input="updateLine(idx, { amount_minor: Number(($event.target as HTMLInputElement).value || 0) })"
                    />
                </div>

                <div v-if="line.method === 'cash'">
                    <label class="mb-1 block text-[11px] font-semibold opacity-75">
                        {{ t('pos.received_cash') }} (minor)
                    </label>
                    <input
                        :value="line.received_minor ?? line.amount_minor"
                        type="number"
                        min="1"
                        class="w-full rounded-lg border px-2.5 py-2 font-mono text-sm font-bold outline-none"
                        :class="darkMode ? 'border-slate-700 bg-slate-900 text-white' : 'border-slate-300 bg-white text-slate-900'"
                        @input="updateLine(idx, { received_minor: Number(($event.target as HTMLInputElement).value || 0) })"
                    />
                </div>

                <div v-else>
                    <label class="mb-1 block text-[11px] font-semibold opacity-75">{{ t('pos.external_ref') }}</label>
                    <input
                        :value="line.external_reference || ''"
                        type="text"
                        class="w-full rounded-lg border px-2.5 py-2 text-xs outline-none"
                        :class="darkMode ? 'border-slate-700 bg-slate-900 text-white' : 'border-slate-300 bg-white text-slate-900'"
                        @input="updateLine(idx, { external_reference: ($event.target as HTMLInputElement).value })"
                    />
                </div>
            </div>

            <p v-if="line.method !== 'cash'" class="text-[11px] font-medium text-amber-600 dark:text-amber-300">
                {{ t('pos.manual_settlement_notice') }}
            </p>
        </div>

        <!-- Tender Totals Summary -->
        <div
            class="space-y-1 rounded-xl border p-3 text-xs"
            :class="darkMode ? 'border-slate-800 bg-slate-950' : 'border-slate-200 bg-slate-50'"
        >
            <div class="flex justify-between">
                <span>{{ t('pos.total') }}</span>
                <span class="font-mono font-bold">{{ formatPosMinor(totalDueMinor, currencyCode, currencyMinorUnit) }}</span>
            </div>
            <div class="flex justify-between">
                <span>{{ t('pos.paid_amount') }}</span>
                <span class="font-mono font-bold text-emerald-500">{{ formatPosMinor(appliedSum, currencyCode, currencyMinorUnit) }}</span>
            </div>
            <div class="flex justify-between">
                <span>{{ t('pos.remaining_amount') }}</span>
                <span class="font-mono font-bold" :class="remainingMinor > 0 ? 'text-amber-500' : 'text-emerald-500'">
                    {{ formatPosMinor(remainingMinor, currencyCode, currencyMinorUnit) }}
                </span>
            </div>
            <div v-if="changeDueMinor > 0" class="flex justify-between text-cyan-500 font-bold">
                <span>{{ t('pos.change_due') }}</span>
                <span class="font-mono">{{ formatPosMinor(changeDueMinor, currencyCode, currencyMinorUnit) }}</span>
            </div>
        </div>
    </div>
</template>
