<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { ArrowLeft, Download, History } from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import {
    downloadPlatformInvoicePdf,
    fetchBillingCycles,
    fetchPlatformInvoices,
    fetchSubscriptionPayments,
    type BillingCycleRecord,
    type PlatformInvoiceRecord,
    type SubscriptionPaymentRecord,
} from '@/services/billingService';
import { formatMoney, triggerBlobDownload } from '@/services/invoiceService';

const { t, locale } = useI18n();
const invoices = ref<PlatformInvoiceRecord[]>([]);
const cycles = ref<BillingCycleRecord[]>([]);
const payments = ref<SubscriptionPaymentRecord[]>([]);
const loading = ref(true);

async function load(): Promise<void> {
    loading.value = true;
    try {
        const [invRes, cycRes, payRes] = await Promise.all([
            fetchPlatformInvoices(),
            fetchBillingCycles(),
            fetchSubscriptionPayments(),
        ]);
        invoices.value = invRes.data;
        cycles.value = cycRes.data;
        payments.value = payRes.data;
    } finally {
        loading.value = false;
    }
}

async function handlePdf(inv: PlatformInvoiceRecord): Promise<void> {
    const blob = await downloadPlatformInvoicePdf(inv.uuid, locale.value);
    triggerBlobDownload(blob, `${inv.invoice_number}.pdf`);
}

onMounted(load);
</script>

<template>
    <RestaurantLayout>
        <div class="space-y-6">
            <RouterLink to="/restaurant/billing" class="inline-flex items-center gap-1.5 text-sm text-(--ros-text-secondary) hover:text-(--ros-primary)">
                <ArrowLeft class="h-4 w-4" />
                {{ t('billing.overview_tab') }}
            </RouterLink>

            <h1 class="flex items-center gap-2 text-2xl font-bold text-(--ros-text-primary)">
                <History class="h-6 w-6 text-(--ros-primary)" />
                {{ t('billing.history_tab') }}
            </h1>

            <SkeletonLoader v-if="loading" variant="table" :count="5" />

            <template v-else>
                <section class="rounded-2xl border border-(--ros-border) bg-white p-5">
                    <h2 class="text-base font-bold">{{ t('billing.platform_invoices') }}</h2>
                    <p v-if="invoices.length === 0" class="mt-3 text-sm text-(--ros-text-secondary)">{{ t('billing.no_invoices') }}</p>
                    <div v-else class="mt-3 overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="border-b border-(--ros-border) text-xs text-(--ros-text-secondary)">
                                <tr>
                                    <th class="py-2 text-start">#</th>
                                    <th class="py-2 text-start">{{ t('billing.date') }}</th>
                                    <th class="py-2 text-start">{{ t('billing.status') }}</th>
                                    <th class="py-2 text-end">{{ t('billing.amount') }}</th>
                                    <th class="py-2 text-end">PDF</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="inv in invoices" :key="inv.uuid" class="border-b border-(--ros-border) last:border-b-0">
                                    <td class="py-2.5 font-mono font-semibold">{{ inv.invoice_number }}</td>
                                    <td class="py-2.5 font-mono text-xs">{{ inv.issued_at?.slice(0, 10) }}</td>
                                    <td class="py-2.5">{{ inv.status }}</td>
                                    <td class="py-2.5 text-end font-mono">{{ formatMoney(inv.total_minor, inv.currency_code, inv.currency_minor_unit || 2, locale) }}</td>
                                    <td class="py-2.5 text-end">
                                        <button type="button" class="inline-flex items-center gap-1 rounded-lg border border-(--ros-border) px-2.5 py-1 text-xs" @click="handlePdf(inv)">
                                            <Download class="h-3.5 w-3.5" />
                                            {{ t('billing.download_pdf') }}
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="rounded-2xl border border-(--ros-border) bg-white p-5">
                    <h2 class="text-base font-bold">{{ t('billing.billing_cycles') }}</h2>
                    <p v-if="cycles.length === 0" class="mt-3 text-sm text-(--ros-text-secondary)">{{ t('billing.no_cycles') }}</p>
                    <div v-else class="mt-3 overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="border-b border-(--ros-border) text-xs text-(--ros-text-secondary)">
                                <tr>
                                    <th class="py-2 text-start">{{ t('billing.period') }}</th>
                                    <th class="py-2 text-start">{{ t('billing.status') }}</th>
                                    <th class="py-2 text-end">{{ t('billing.amount') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="cyc in cycles" :key="cyc.uuid" class="border-b border-(--ros-border) last:border-b-0">
                                    <td class="py-2.5 font-mono text-xs">{{ cyc.period_start }} - {{ cyc.period_end }}</td>
                                    <td class="py-2.5">{{ cyc.status }}</td>
                                    <td class="py-2.5 text-end font-mono">{{ formatMoney(cyc.total_minor, cyc.currency_code, 2, locale) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="rounded-2xl border border-(--ros-border) bg-white p-5">
                    <h2 class="text-base font-bold">{{ t('billing.payments') }}</h2>
                    <p v-if="payments.length === 0" class="mt-3 text-sm text-(--ros-text-secondary)">{{ t('billing.no_payments') }}</p>
                    <div v-else class="mt-3 overflow-x-auto">
                        <table class="w-full text-sm">
                            <thead class="border-b border-(--ros-border) text-xs text-(--ros-text-secondary)">
                                <tr>
                                    <th class="py-2 text-start">{{ t('billing.provider') }}</th>
                                    <th class="py-2 text-start">{{ t('billing.status') }}</th>
                                    <th class="py-2 text-end">{{ t('billing.amount') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="pay in payments" :key="pay.uuid" class="border-b border-(--ros-border) last:border-b-0">
                                    <td class="py-2.5 font-mono text-xs">{{ pay.gateway_provider || pay.payment_method }}</td>
                                    <td class="py-2.5">{{ pay.status }}</td>
                                    <td class="py-2.5 text-end font-mono">{{ formatMoney(pay.amount_minor, pay.currency_code, 2, locale) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </template>
        </div>
    </RestaurantLayout>
</template>
