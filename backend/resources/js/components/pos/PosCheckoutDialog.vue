<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { CheckCircle2, X } from 'lucide-vue-next';
import PosSplitPayment from '@/components/pos/PosSplitPayment.vue';
import { formatPosMinor, type PosPaymentInput } from '@/services/posService';

const props = defineProps<{
    open: boolean;
    totalDueMinor: number;
    allowPartialPayment: boolean;
    currencyCode: string;
    currencyMinorUnit: number;
    darkMode: boolean;
    submitting: boolean;
    errorMessage?: string;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
    (e: 'confirm', payments: PosPaymentInput[]): void;
}>();

const { t } = useI18n();
const payments = ref<PosPaymentInput[]>([{ method: 'cash', amount_minor: 0, received_minor: 0 }]);

watch(
    () => [props.open, props.totalDueMinor] as const,
    ([isOpen, total]) => {
        if (isOpen) {
            payments.value = [{ method: 'cash', amount_minor: total, received_minor: total }];
        }
    },
    { immediate: true }
);

const appliedSum = computed(() =>
    payments.value.reduce((acc, p) => acc + Math.max(0, Number(p.amount_minor || 0)), 0)
);

const canSubmit = computed(() => {
    if (appliedSum.value <= 0 || appliedSum.value > props.totalDueMinor) return false;
    if (!props.allowPartialPayment && appliedSum.value < props.totalDueMinor) return false;
    return payments.value.every((p) => {
        if (p.amount_minor <= 0) return false;
        if (p.method === 'cash' && Number(p.received_minor ?? p.amount_minor) < p.amount_minor) return false;
        return true;
    });
});
</script>

<template>
    <div
        v-if="open"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 p-4"
        role="dialog"
        aria-modal="true"
    >
        <div
            class="max-h-[92vh] w-full max-w-xl overflow-y-auto rounded-2xl border p-6 shadow-2xl"
            :class="darkMode ? 'border-slate-800 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-900'"
        >
            <div class="flex items-center justify-between border-b pb-3" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
                <div>
                    <h3 class="text-lg font-extrabold">{{ t('pos.checkout_title') }}</h3>
                    <p class="font-mono text-sm font-bold text-(--ros-primary)">
                        {{ formatPosMinor(totalDueMinor, currencyCode, currencyMinorUnit) }}
                    </p>
                </div>
                <button type="button" @click="emit('close')">
                    <X class="h-5 w-5" />
                </button>
            </div>

            <div
                v-if="errorMessage"
                role="alert"
                class="mt-3 rounded-xl border border-red-500/45 bg-red-600/15 px-3 py-2 text-xs font-semibold text-red-500"
            >
                {{ errorMessage }}
            </div>

            <div class="mt-4">
                <PosSplitPayment
                    v-model="payments"
                    :total-due-minor="totalDueMinor"
                    :currency-code="currencyCode"
                    :currency-minor-unit="currencyMinorUnit"
                    :dark-mode="darkMode"
                />
            </div>

            <div class="mt-5 flex justify-end gap-2">
                <button
                    type="button"
                    class="rounded-xl border px-4 py-2.5 text-xs font-bold"
                    :class="darkMode ? 'border-slate-700 text-slate-200' : 'border-slate-300 text-slate-700'"
                    @click="emit('close')"
                >
                    {{ t('pos.close_dialog') }}
                </button>
                <button
                    type="button"
                    :disabled="!canSubmit || submitting"
                    class="inline-flex min-h-11 items-center gap-1.5 rounded-xl bg-emerald-600 px-5 text-sm font-extrabold text-white transition hover:bg-emerald-500 disabled:opacity-50"
                    @click="emit('confirm', payments)"
                >
                    <CheckCircle2 class="h-4 w-4" />
                    <span>{{ t('pos.confirm_payment') }}</span>
                </button>
            </div>
        </div>
    </div>
</template>
