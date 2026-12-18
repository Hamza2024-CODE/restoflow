<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { Printer } from 'lucide-vue-next';
import InvoicePreview from '@/components/invoices/InvoicePreview.vue';
import type { CustomerInvoiceRecord, InvoiceFormat } from '@/services/invoiceService';

defineProps<{
    invoice: CustomerInvoiceRecord;
    format: InvoiceFormat;
}>();

const { t } = useI18n();

function handlePrint(): void {
    window.print();
}
</script>

<template>
    <div class="space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2 print:hidden">
            <p class="text-xs text-(--ros-text-secondary)">{{ t('invoices.print_note') }}</p>
            <button
                type="button"
                class="inline-flex items-center gap-2 rounded-xl border border-(--ros-border) bg-white px-4 py-2 text-sm font-medium text-(--ros-text-primary) hover:border-(--ros-primary)"
                @click="handlePrint"
            >
                <Printer class="h-4 w-4" />
                {{ t('invoices.print_browser') }}
            </button>
        </div>
        <div class="invoice-print-target">
            <InvoicePreview :invoice="invoice" :format="format" />
        </div>
    </div>
</template>
