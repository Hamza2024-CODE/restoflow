<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { formatPosMinor } from '@/services/posService';

defineProps<{
    report: any;
    currencyCode: string;
    currencyMinorUnit: number;
    darkMode: boolean;
}>();

const { t } = useI18n();
</script>

<template>
    <div v-if="report" class="space-y-4">
        <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
            <div class="rounded-xl border p-3.5" :class="darkMode ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                <p class="text-[11px] font-bold uppercase opacity-70">{{ t('pos.opening_float') }}</p>
                <p class="mt-1 font-mono text-lg font-extrabold">
                    {{ formatPosMinor(report.summary.opening_balance_minor, currencyCode, currencyMinorUnit) }}
                </p>
            </div>
            <div class="rounded-xl border p-3.5" :class="darkMode ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                <p class="text-[11px] font-bold uppercase opacity-70">{{ t('pos.gross_sales') }}</p>
                <p class="mt-1 font-mono text-lg font-extrabold text-emerald-500">
                    {{ formatPosMinor(report.summary.total_sales_minor, currencyCode, currencyMinorUnit) }}
                </p>
            </div>
            <div class="rounded-xl border p-3.5" :class="darkMode ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                <p class="text-[11px] font-bold uppercase opacity-70">{{ t('pos.refunds_total') }}</p>
                <p class="mt-1 font-mono text-lg font-extrabold text-red-500">
                    {{ formatPosMinor(report.summary.total_refunds_minor, currencyCode, currencyMinorUnit) }}
                </p>
            </div>
            <div class="rounded-xl border p-3.5" :class="darkMode ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                <p class="text-[11px] font-bold uppercase opacity-70">{{ t('pos.expected_cash') }}</p>
                <p class="mt-1 font-mono text-lg font-extrabold text-(--ros-primary)">
                    {{ formatPosMinor(report.summary.expected_cash_minor, currencyCode, currencyMinorUnit) }}
                </p>
            </div>
        </div>

        <div class="rounded-2xl border p-4" :class="darkMode ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
            <h3 class="mb-3 text-sm font-extrabold">{{ t('pos.payment_method') }} — {{ t('pos.breakdown') }}</h3>
            <div class="grid grid-cols-1 gap-2 sm:grid-cols-3 text-xs">
                <div class="flex justify-between rounded-xl border p-3" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
                    <span>{{ t('pos.method_cash') }}</span>
                    <span class="font-mono font-bold">{{ formatPosMinor(report.summary.sales_by_method_minor.cash || 0, currencyCode, currencyMinorUnit) }}</span>
                </div>
                <div class="flex justify-between rounded-xl border p-3" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
                    <span>{{ t('pos.method_manual_card') }}</span>
                    <span class="font-mono font-bold">{{ formatPosMinor(report.summary.sales_by_method_minor.manual_card || 0, currencyCode, currencyMinorUnit) }}</span>
                </div>
                <div class="flex justify-between rounded-xl border p-3" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
                    <span>{{ t('pos.method_manual_other') }}</span>
                    <span class="font-mono font-bold">{{ formatPosMinor(report.summary.sales_by_method_minor.manual_other || 0, currencyCode, currencyMinorUnit) }}</span>
                </div>
            </div>
        </div>

        <!-- Immutable Ledger Entries -->
        <div class="overflow-x-auto rounded-2xl border" :class="darkMode ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
            <table class="w-full text-start text-xs">
                <thead class="border-b opacity-75" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
                    <tr>
                        <th class="px-4 py-3 text-start">{{ t('pos.type_col') }}</th>
                        <th class="px-4 py-3 text-start">{{ t('pos.method_col') }}</th>
                        <th class="px-4 py-3 text-start">{{ t('pos.reason_col') }}</th>
                        <th class="px-4 py-3 text-end">{{ t('pos.amount_col') }}</th>
                        <th class="px-4 py-3 text-end">{{ t('pos.drawer_after_col') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="tx in report.transactions" :key="tx.uuid" class="border-b last:border-0" :class="darkMode ? 'border-slate-800/70' : 'border-slate-100'">
                        <td class="px-4 py-2.5 font-bold uppercase">{{ tx.type }}</td>
                        <td class="px-4 py-2.5">{{ tx.payment_method }}</td>
                        <td class="px-4 py-2.5 opacity-80">{{ tx.reason }}</td>
                        <td class="px-4 py-2.5 text-end font-mono font-bold" :class="tx.direction === 'out' ? 'text-red-500' : 'text-emerald-500'">
                            {{ tx.direction === 'out' ? '-' : '+' }} {{ formatPosMinor(tx.amount_minor, currencyCode, currencyMinorUnit) }}
                        </td>
                        <td class="px-4 py-2.5 text-end font-mono">{{ formatPosMinor(tx.balance_after_minor, currencyCode, currencyMinorUnit) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
