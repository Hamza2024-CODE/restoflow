<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { ArrowLeft, Download, FileMinus2 } from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import InvoiceFormatSelector from '@/components/invoices/InvoiceFormatSelector.vue';
import InvoicePrintLayout from '@/components/invoices/InvoicePrintLayout.vue';
import {
    downloadCreditNotePdf,
    downloadInvoicePdf,
    fetchInvoice,
    formatMoney,
    triggerBlobDownload,
    type CustomerInvoiceRecord,
    type InvoiceFormat,
} from '@/services/invoiceService';

const route = useRoute();
const { t, locale } = useI18n();

const invoice = ref<CustomerInvoiceRecord | null>(null);
const selectedFormat = ref<InvoiceFormat>('a4');
const loading = ref(true);
const errorMsg = ref('');

async function load(): Promise<void> {
    loading.value = true;
    errorMsg.value = '';
    try {
        const data = await fetchInvoice(String(route.params.id));
        invoice.value = data;
        selectedFormat.value = data.format_template || 'a4';
    } catch {
        errorMsg.value = 'Unable to load invoice record.';
    } finally {
        loading.value = false;
    }
}

async function handleDownloadPdf(): Promise<void> {
    if (!invoice.value) return;
    const blob = await downloadInvoicePdf(invoice.value.uuid, selectedFormat.value, locale.value);
    triggerBlobDownload(blob, `${invoice.value.invoice_number}_${selectedFormat.value}.pdf`);
}

async function handleDownloadCreditPdf(uuid: string, number: string): Promise<void> {
    const blob = await downloadCreditNotePdf(uuid, locale.value);
    triggerBlobDownload(blob, `${number}.pdf`);
}

onMounted(load);
</script>

<template>
    <RestaurantLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-3 print:hidden">
                <RouterLink to="/restaurant/invoices" class="inline-flex items-center gap-1.5 text-sm font-medium text-(--ros-text-secondary) hover:text-(--ros-primary)">
                    <ArrowLeft class="h-4 w-4" />
                    {{ t('invoices.title') }}
                </RouterLink>
                <div v-if="invoice" class="flex flex-wrap gap-2">
                    <RouterLink
                        :to="`/restaurant/invoices/${invoice.uuid}/credit-note`"
                        class="inline-flex items-center gap-2 rounded-xl border border-red-200 bg-red-50 px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-100"
                    >
                        <FileMinus2 class="h-4 w-4" />
                        {{ t('invoices.issue_credit_note') }}
                    </RouterLink>
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl bg-(--ros-primary) px-4 py-2 text-sm font-semibold text-white hover:opacity-90"
                        @click="handleDownloadPdf"
                    >
                        <Download class="h-4 w-4" />
                        {{ t('invoices.download_pdf') }}
                    </button>
                </div>
            </div>

            <p v-if="errorMsg" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ errorMsg }}</p>
            <SkeletonLoader v-else-if="loading" variant="detail" />

            <template v-else-if="invoice">
                <div class="print:hidden">
                    <InvoiceFormatSelector v-model="selectedFormat" />
                </div>

                <InvoicePrintLayout :invoice="invoice" :format="selectedFormat" />

                <section v-if="invoice.credit_notes && invoice.credit_notes.length > 0" class="rounded-2xl border border-(--ros-border) bg-white p-5 print:hidden">
                    <h2 class="text-base font-bold text-(--ros-text-primary)">{{ t('invoices.credit_notes') }}</h2>
                    <div class="mt-3 overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="border-b border-(--ros-border) text-xs text-(--ros-text-secondary)">
                                <tr>
                                    <th class="py-2 text-start">{{ t('invoices.credit_number') }}</th>
                                    <th class="py-2 text-start">{{ t('invoices.credit_type') }}</th>
                                    <th class="py-2 text-start">{{ t('invoices.status') }}</th>
                                    <th class="py-2 text-end">{{ t('invoices.credited') }}</th>
                                    <th class="py-2 text-end">{{ t('invoices.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="cn in invoice.credit_notes" :key="cn.uuid" class="border-b border-(--ros-border) last:border-b-0">
                                    <td class="py-2.5 font-mono font-semibold">{{ cn.credit_note_number }}</td>
                                    <td class="py-2.5">{{ cn.credit_type }}</td>
                                    <td class="py-2.5">{{ cn.status }}</td>
                                    <td class="py-2.5 text-end font-mono text-red-600">
                                        -{{ formatMoney(cn.total_credited_minor, cn.currency_code, cn.currency_minor_unit || 2, locale) }}
                                    </td>
                                    <td class="py-2.5 text-end">
                                        <button
                                            type="button"
                                            class="inline-flex items-center gap-1 rounded-lg border border-(--ros-border) px-2.5 py-1 text-xs font-medium hover:border-(--ros-primary)"
                                            @click="handleDownloadCreditPdf(cn.uuid, cn.credit_note_number)"
                                        >
                                            <Download class="h-3 w-3" />
                                            PDF
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </template>
        </div>
    </RestaurantLayout>
</template>
