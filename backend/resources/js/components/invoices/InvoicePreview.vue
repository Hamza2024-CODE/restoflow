<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { Lock, ShieldCheck } from 'lucide-vue-next';
import { formatMoney, pickLocalized, type CustomerInvoiceRecord, type InvoiceFormat } from '@/services/invoiceService';

const props = defineProps<{
    invoice: CustomerInvoiceRecord;
    format: InvoiceFormat;
}>();

const { t, locale } = useI18n();

const activeLocale = computed(() => props.invoice.locale || locale.value || 'en');
const isRtl = computed(() => activeLocale.value === 'ar');

const widthClass = computed(() => {
    if (props.format === 'thermal_58mm') return 'max-w-[240px] mx-auto text-xs';
    if (props.format === 'thermal_80mm') return 'max-w-[320px] mx-auto text-sm';
    return 'w-full text-sm';
});

const restaurantName = computed(() => String(props.invoice.restaurant_snapshot?.legal_name || props.invoice.restaurant_snapshot?.name || ''));
const restaurantAddress = computed(() => String(props.invoice.restaurant_snapshot?.address_line || ''));
const customerName = computed(() => String(props.invoice.customer_snapshot?.name || ''));
const orderRef = computed(() => String(props.invoice.customer_snapshot?.order_number || props.invoice.order?.order_number || ''));
const templateNotice = computed(() => String(props.invoice.legal_snapshot?.template_notice || t('invoices.template_notice')));
const minorUnit = computed(() => props.invoice.currency_minor_unit || 2);
</script>

<template>
    <div
        class="rounded-2xl border border-(--ros-border) bg-white p-6 text-(--ros-text-primary) shadow-xs"
        :class="widthClass"
        :dir="isRtl ? 'rtl' : 'ltr'"
    >
        <div class="flex flex-wrap items-start justify-between gap-4 border-b border-(--ros-border) pb-4">
            <div class="min-w-0">
                <h3 class="text-lg font-bold text-(--ros-text-primary)">{{ restaurantName }}</h3>
                <p v-if="restaurantAddress" class="text-xs text-(--ros-text-secondary)">{{ restaurantAddress }}</p>
                <div class="mt-2 flex flex-wrap gap-2 text-[11px] text-(--ros-text-secondary)">
                    <span v-if="invoice.legal_snapshot?.commercial_register_number">RC: {{ invoice.legal_snapshot.commercial_register_number }}</span>
                    <span v-if="invoice.legal_snapshot?.tax_id_number">NIF: {{ invoice.legal_snapshot.tax_id_number }}</span>
                    <span v-if="invoice.legal_snapshot?.statistical_id_nis">NIS: {{ invoice.legal_snapshot.statistical_id_nis }}</span>
                </div>
            </div>
            <div class="text-end">
                <p class="font-mono text-base font-bold text-(--ros-primary)">{{ invoice.invoice_number }}</p>
                <p class="text-xs text-(--ros-text-secondary)">{{ t('invoices.order_ref') }}: {{ orderRef }}</p>
                <span class="mt-1 inline-flex items-center gap-1 rounded-full bg-emerald-50 px-2 py-0.5 text-[11px] font-medium text-emerald-700">
                    <Lock class="h-3 w-3" />
                    {{ t('invoices.immutable_badge') }}
                </span>
            </div>
        </div>

        <div class="mt-4 rounded-xl bg-(--ros-bg-light) px-3.5 py-2.5 text-xs">
            <span class="font-semibold">{{ t('invoices.customer') }}:</span> {{ customerName }}
        </div>

        <div class="mt-4 overflow-x-auto">
            <table class="w-full border-collapse">
                <thead>
                    <tr class="border-b border-(--ros-border) text-xs font-semibold text-(--ros-text-secondary)">
                        <th class="py-2 text-start">{{ t('invoices.item_col') }}</th>
                        <th class="py-2 text-center">{{ t('invoices.qty_col') }}</th>
                        <th class="py-2 text-end">{{ t('invoices.total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="item in invoice.items || []"
                        :key="item.id"
                        class="border-b border-(--ros-border) last:border-b-0"
                    >
                        <td class="py-2.5 text-start break-words">
                            <span class="font-medium">{{ pickLocalized(item.product_name, activeLocale) }}</span>
                            <span v-if="item.variation_name" class="text-xs text-(--ros-text-secondary)">
                                ({{ pickLocalized(item.variation_name, activeLocale) }})
                            </span>
                        </td>
                        <td class="py-2.5 text-center font-mono">{{ item.quantity }}</td>
                        <td class="py-2.5 text-end font-mono font-medium">
                            {{ formatMoney(item.line_total_minor, invoice.currency_code, minorUnit, activeLocale) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="mt-4 space-y-1.5 border-t border-(--ros-border) pt-3 text-xs">
            <div class="flex justify-between">
                <span class="text-(--ros-text-secondary)">{{ t('invoices.subtotal') }}</span>
                <span class="font-mono">{{ formatMoney(invoice.subtotal_minor, invoice.currency_code, minorUnit, activeLocale) }}</span>
            </div>
            <div v-if="invoice.discount_minor > 0" class="flex justify-between text-emerald-700">
                <span>{{ t('invoices.discount') }}</span>
                <span class="font-mono">-{{ formatMoney(invoice.discount_minor, invoice.currency_code, minorUnit, activeLocale) }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-(--ros-text-secondary)">{{ t('invoices.tax') }}</span>
                <span class="font-mono">{{ formatMoney(invoice.tax_minor, invoice.currency_code, minorUnit, activeLocale) }}</span>
            </div>
            <div v-if="invoice.service_charge_minor > 0" class="flex justify-between">
                <span class="text-(--ros-text-secondary)">{{ t('invoices.service_charge') }}</span>
                <span class="font-mono">{{ formatMoney(invoice.service_charge_minor, invoice.currency_code, minorUnit, activeLocale) }}</span>
            </div>
            <div class="flex justify-between border-t border-(--ros-border) pt-2 text-sm font-bold">
                <span>{{ t('invoices.total') }}</span>
                <span class="font-mono">{{ formatMoney(invoice.total_minor, invoice.currency_code, minorUnit, activeLocale) }}</span>
            </div>
            <div v-if="invoice.credited_minor > 0" class="flex justify-between text-red-600">
                <span>{{ t('invoices.credited') }}</span>
                <span class="font-mono">-{{ formatMoney(invoice.credited_minor, invoice.currency_code, minorUnit, activeLocale) }}</span>
            </div>
        </div>

        <div class="mt-4 flex items-center gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-[11px] text-amber-800">
            <ShieldCheck class="h-3.5 w-3.5 shrink-0" />
            <span>{{ templateNotice }}</span>
        </div>
    </div>
</template>
