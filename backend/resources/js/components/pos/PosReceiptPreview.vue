<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { Printer, Receipt, X } from 'lucide-vue-next';
import { formatPosMinor, type PosReceiptPayload } from '@/services/posService';
import type { LocaleCode, LocalizedText } from '@/types';

defineProps<{
    receipt: PosReceiptPayload | null;
    darkMode?: boolean;
}>();

const emit = defineEmits<{
    (e: 'close'): void;
}>();

const { t, locale } = useI18n();

function pickName(map: LocalizedText | null | undefined): string {
    if (!map) return '';
    const loc = locale.value as LocaleCode;
    return map[loc] || map.en || map.fr || map.ar || '';
}

function triggerPrint(): void {
    if (typeof window !== 'undefined' && typeof window.print === 'function') {
        window.print();
    }
}
</script>

<template>
    <div
        v-if="receipt"
        class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 p-4"
        role="dialog"
        aria-modal="true"
    >
        <div class="max-h-[92vh] w-full max-w-md overflow-y-auto rounded-2xl border border-slate-200 bg-white p-6 text-slate-900 shadow-2xl">
            <div class="flex items-center justify-between border-b border-slate-200 pb-3 print:hidden">
                <div class="flex items-center gap-2">
                    <Receipt class="h-5 w-5 text-(--ros-primary)" />
                    <h3 class="text-base font-extrabold">{{ t('pos.receipt_title') }}</h3>
                </div>
                <div class="flex items-center gap-2">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-(--ros-primary) px-3 py-1.5 text-xs font-bold text-white"
                        @click="triggerPrint"
                    >
                        <Printer class="h-3.5 w-3.5" />
                        <span>{{ t('pos.print_receipt') }}</span>
                    </button>
                    <button type="button" @click="emit('close')">
                        <X class="h-4 w-4" />
                    </button>
                </div>
            </div>

            <!-- Printable Ticket Body -->
            <div class="mt-4 space-y-3 font-mono text-xs">
                <div class="text-center">
                    <p class="text-base font-extrabold uppercase">{{ receipt.restaurant.name }}</p>
                    <p v-if="receipt.restaurant.address">{{ receipt.restaurant.address }} {{ receipt.restaurant.city }}</p>
                    <p v-if="receipt.restaurant.phone">{{ receipt.restaurant.phone }}</p>
                    <p v-if="receipt.restaurant.tax_id_number" class="opacity-75">NIF: {{ receipt.restaurant.tax_id_number }}</p>
                </div>

                <div class="space-y-1 border-y border-dashed border-slate-300 py-2">
                    <div class="flex justify-between">
                        <span>{{ t('orders.order_number') }}</span>
                        <span class="font-bold">#{{ receipt.order_number }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>{{ t('orders.status') }}</span>
                        <span>{{ receipt.order_type }}</span>
                    </div>
                    <div v-if="receipt.table_label" class="flex justify-between">
                        <span>{{ t('orders.table') }}</span>
                        <span>{{ receipt.table_label }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>{{ t('pos.cashier_label') }}</span>
                        <span>{{ receipt.cashier_name }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span>{{ t('pos.customer_label') }}</span>
                        <span>{{ receipt.customer_name }}</span>
                    </div>
                </div>

                <div class="space-y-2 border-b border-dashed border-slate-300 pb-2">
                    <div v-for="item in receipt.items" :key="item.id" class="space-y-0.5">
                        <div class="flex justify-between font-bold">
                            <span>{{ item.quantity }}x {{ pickName(item.name) }}</span>
                            <span>{{ formatPosMinor(item.line_total_minor, receipt.currency_code, receipt.currency_minor_unit) }}</span>
                        </div>
                        <p v-if="item.variation" class="ps-3 text-[11px] opacity-75">{{ pickName(item.variation) }}</p>
                        <p v-for="(ex, idx) in item.extras" :key="idx" class="ps-3 text-[11px] opacity-75">
                            + {{ pickName(ex.name) }} x{{ ex.quantity }}
                        </p>
                    </div>
                </div>

                <div class="space-y-1">
                    <div class="flex justify-between">
                        <span>{{ t('pos.subtotal') }}</span>
                        <span>{{ formatPosMinor(receipt.subtotal_minor, receipt.currency_code, receipt.currency_minor_unit) }}</span>
                    </div>
                    <div v-if="receipt.discount_minor > 0" class="flex justify-between">
                        <span>{{ t('pos.discount') }}</span>
                        <span>- {{ formatPosMinor(receipt.discount_minor, receipt.currency_code, receipt.currency_minor_unit) }}</span>
                    </div>
                    <div v-if="receipt.tax_minor > 0" class="flex justify-between">
                        <span>{{ receipt.tax_inclusive ? t('pos.tax_incl') : t('pos.tax_excl') }}</span>
                        <span>{{ formatPosMinor(receipt.tax_minor, receipt.currency_code, receipt.currency_minor_unit) }}</span>
                    </div>
                    <div v-if="receipt.service_charge_minor > 0" class="flex justify-between">
                        <span>{{ t('pos.service_charge') }}</span>
                        <span>{{ formatPosMinor(receipt.service_charge_minor, receipt.currency_code, receipt.currency_minor_unit) }}</span>
                    </div>
                    <div class="flex justify-between border-t border-slate-300 pt-1 text-sm font-extrabold">
                        <span>{{ t('pos.total') }}</span>
                        <span>{{ formatPosMinor(receipt.total_minor, receipt.currency_code, receipt.currency_minor_unit) }}</span>
                    </div>
                </div>

                <div class="space-y-1 border-t border-dashed border-slate-300 pt-2">
                    <div v-for="pay in receipt.payments" :key="pay.uuid" class="flex justify-between">
                        <span>{{ pay.method.toUpperCase() }}</span>
                        <span>{{ formatPosMinor(pay.amount_minor, receipt.currency_code, receipt.currency_minor_unit) }}</span>
                    </div>
                    <div class="flex justify-between font-bold">
                        <span>{{ t('pos.paid_amount') }}</span>
                        <span>{{ formatPosMinor(receipt.paid_minor, receipt.currency_code, receipt.currency_minor_unit) }}</span>
                    </div>
                    <div v-if="receipt.change_due_minor > 0" class="flex justify-between font-bold">
                        <span>{{ t('pos.change_due') }}</span>
                        <span>{{ formatPosMinor(receipt.change_due_minor, receipt.currency_code, receipt.currency_minor_unit) }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
