<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { Download, Eye, FilePlus2, FileText, Lock, Search } from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import {
    downloadInvoicePdf,
    formatMoney,
    listInvoices,
    triggerBlobDownload,
    type CustomerInvoiceRecord,
} from '@/services/invoiceService';

const { t, locale } = useI18n();
const loading = ref(true);
const errorMsg = ref('');
const search = ref('');
const statusFilter = ref('');
const invoices = ref<CustomerInvoiceRecord[]>([]);

async function load(): Promise<void> {
    loading.value = true;
    errorMsg.value = '';
    try {
        const res = await listInvoices({
            search: search.value.trim() || undefined,
            document_status: statusFilter.value || undefined,
        });
        invoices.value = res.data;
    } catch {
        errorMsg.value = 'Failed to load customer invoices.';
    } finally {
        loading.value = false;
    }
}

async function handleDownload(inv: CustomerInvoiceRecord): Promise<void> {
    const blob = await downloadInvoicePdf(inv.uuid, inv.format_template || 'a4', locale.value);
    triggerBlobDownload(blob, `${inv.invoice_number}.pdf`);
}

function statusBadge(status: CustomerInvoiceRecord['document_status']): string {
    if (status === 'fully_credited') return 'bg-red-50 text-red-700 border-red-200';
    if (status === 'partially_credited') return 'bg-amber-50 text-amber-800 border-amber-200';
    return 'bg-emerald-50 text-emerald-700 border-emerald-200';
}

function statusLabel(status: CustomerInvoiceRecord['document_status']): string {
    if (status === 'fully_credited') return t('invoices.status_fully_credited');
    if (status === 'partially_credited') return t('invoices.status_partially_credited');
    return t('invoices.status_issued');
}

onMounted(load);
</script>

<template>
    <RestaurantLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="flex items-center gap-2.5 text-2xl font-bold text-(--ros-text-primary)">
                        <FileText class="h-6 w-6 text-(--ros-primary)" />
                        {{ t('invoices.title') }}
                    </h1>
                    <p class="mt-1 text-sm text-(--ros-text-secondary)">{{ t('invoices.subtitle') }}</p>
                </div>
                <RouterLink
                    to="/restaurant/invoices/issue"
                    class="inline-flex items-center gap-2 rounded-xl bg-(--ros-primary) px-4 py-2.5 text-sm font-semibold text-white hover:opacity-90"
                >
                    <FilePlus2 class="h-4 w-4" />
                    {{ t('invoices.issue_new') }}
                </RouterLink>
            </div>

            <div class="flex flex-wrap gap-3">
                <div class="relative min-w-[240px] flex-1">
                    <Search class="pointer-events-none absolute start-3 top-2.5 h-4 w-4 text-(--ros-text-secondary)" />
                    <input
                        v-model="search"
                        type="search"
                        :placeholder="t('invoices.search_placeholder')"
                        class="w-full rounded-xl border border-(--ros-border) bg-white py-2 ps-9 pe-3 text-sm focus:border-(--ros-primary) focus:outline-none"
                        @keyup.enter="load"
                    />
                </div>
                <select
                    v-model="statusFilter"
                    class="rounded-xl border border-(--ros-border) bg-white px-3 py-2 text-sm"
                    @change="load"
                >
                    <option value="">{{ t('invoices.status') }}: {{ t('invoices.all_filter') }}</option>
                    <option value="issued">{{ t('invoices.status_issued') }}</option>
                    <option value="partially_credited">{{ t('invoices.status_partially_credited') }}</option>
                    <option value="fully_credited">{{ t('invoices.status_fully_credited') }}</option>
                </select>
            </div>

            <p v-if="errorMsg" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ errorMsg }}</p>

            <div class="overflow-x-auto rounded-2xl border border-(--ros-border) bg-white">
                <SkeletonLoader v-if="loading" variant="table" :count="6" />
                <div v-else-if="invoices.length === 0" class="p-8 text-center text-sm text-(--ros-text-secondary)">
                    {{ t('invoices.empty') }}
                </div>
                <table v-else class="w-full text-start text-sm">
                    <thead class="border-b border-(--ros-border) bg-(--ros-bg-light) text-xs font-semibold text-(--ros-text-secondary)">
                        <tr>
                            <th class="px-4 py-3 text-start">{{ t('invoices.invoice_number') }}</th>
                            <th class="px-4 py-3 text-start">{{ t('invoices.order_ref') }}</th>
                            <th class="px-4 py-3 text-start">{{ t('invoices.status') }}</th>
                            <th class="px-4 py-3 text-end">{{ t('invoices.total') }}</th>
                            <th class="px-4 py-3 text-end">{{ t('invoices.credited') }}</th>
                            <th class="px-4 py-3 text-end">{{ t('invoices.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr
                            v-for="inv in invoices"
                            :key="inv.uuid"
                            class="border-b border-(--ros-border) last:border-b-0 hover:bg-(--ros-bg-light)/50"
                        >
                            <td class="px-4 py-3 font-mono font-semibold text-(--ros-text-primary)">
                                <span class="inline-flex items-center gap-1.5">
                                    <Lock class="h-3.5 w-3.5 text-emerald-600" />
                                    {{ inv.invoice_number }}
                                </span>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs text-(--ros-text-secondary)">
                                {{ inv.order?.order_number || inv.customer_snapshot?.order_number || '-' }}
                            </td>
                            <td class="px-4 py-3">
                                <span class="inline-flex rounded-full border px-2.5 py-0.5 text-xs font-medium" :class="statusBadge(inv.document_status)">
                                    {{ statusLabel(inv.document_status) }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-end font-mono font-medium">
                                {{ formatMoney(inv.total_minor, inv.currency_code, inv.currency_minor_unit || 2, locale) }}
                            </td>
                            <td class="px-4 py-3 text-end font-mono text-red-600">
                                {{ inv.credited_minor > 0 ? '-' + formatMoney(inv.credited_minor, inv.currency_code, inv.currency_minor_unit || 2, locale) : '-' }}
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex justify-end gap-2">
                                    <RouterLink
                                        :to="`/restaurant/invoices/${inv.uuid}`"
                                        class="inline-flex items-center gap-1 rounded-lg border border-(--ros-border) px-2.5 py-1.5 text-xs font-medium hover:border-(--ros-primary)"
                                    >
                                        <Eye class="h-3.5 w-3.5" />
                                        {{ t('invoices.view_details') }}
                                    </RouterLink>
                                    <button
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-lg border border-(--ros-border) px-2.5 py-1.5 text-xs font-medium hover:border-(--ros-primary)"
                                        @click="handleDownload(inv)"
                                    >
                                        <Download class="h-3.5 w-3.5" />
                                        PDF
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </RestaurantLayout>
</template>
