<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { ArrowLeft, FileMinus2 } from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import {
    createCreditNote,
    fetchInvoice,
    formatMoney,
    pickLocalized,
    type CreditNoteType,
    type CustomerInvoiceRecord,
} from '@/services/invoiceService';

const route = useRoute();
const router = useRouter();
const { t, locale } = useI18n();

const invoice = ref<CustomerInvoiceRecord | null>(null);
const creditType = ref<CreditNoteType>('partial');
const reason = ref('');
const amountMinor = ref<number>(0);
const selectedQty = ref<Record<number, number>>({});
const submitting = ref(false);
const errorMsg = ref('');

async function load(): Promise<void> {
    try {
        const data = await fetchInvoice(String(route.params.id));
        invoice.value = data;
        amountMinor.value = Math.max(0, data.total_minor - data.credited_minor);
    } catch {
        errorMsg.value = t('invoices.load_failed');
    }
}

async function handleSubmit(): Promise<void> {
    if (!invoice.value) return;
    submitting.value = true;
    errorMsg.value = '';
    try {
        const itemsPayload = Object.entries(selectedQty.value)
            .filter(([, qty]) => qty > 0)
            .map(([id, qty]) => ({ invoice_item_id: Number(id), quantity: qty }));

        await createCreditNote(invoice.value.uuid, {
            credit_type: creditType.value,
            reason: reason.value.trim(),
            ...(creditType.value === 'partial' ? { amount_minor: Number(amountMinor.value) } : {}),
            ...(creditType.value === 'item' ? { items: itemsPayload } : {}),
            locale: locale.value,
        });

        await router.push(`/restaurant/invoices/${invoice.value.uuid}`);
    } catch (err: unknown) {
        const msg = (err as { response?: { data?: { message?: string } } })?.response?.data?.message;
        errorMsg.value = msg || t('invoices.credit_failed');
    } finally {
        submitting.value = false;
    }
}

onMounted(load);
</script>

<template>
    <RestaurantLayout>
        <div class="mx-auto max-w-2xl space-y-6">
            <RouterLink
                v-if="invoice"
                :to="`/restaurant/invoices/${invoice.uuid}`"
                class="inline-flex items-center gap-1.5 text-sm text-(--ros-text-secondary) hover:text-(--ros-primary)"
            >
                <ArrowLeft class="h-4 w-4" />
                {{ invoice.invoice_number }}
            </RouterLink>

            <h1 class="flex items-center gap-2 text-2xl font-bold text-(--ros-text-primary)">
                <FileMinus2 class="h-6 w-6 text-red-600" />
                {{ t('invoices.issue_credit_note') }}
            </h1>

            <form v-if="invoice" class="space-y-5 rounded-2xl border border-(--ros-border) bg-white p-6" @submit.prevent="handleSubmit">
                <p v-if="errorMsg" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ errorMsg }}</p>

                <div class="rounded-xl bg-(--ros-bg-light) px-4 py-3 text-sm">
                    <span class="text-(--ros-text-secondary)">{{ t('invoices.original_invoice') }}:</span>
                    <strong class="ms-2 font-mono">{{ invoice.invoice_number }}</strong>
                    <span class="ms-4 text-(--ros-text-secondary)">{{ t('invoices.remaining') }}:</span>
                    <strong class="ms-2 font-mono">
                        {{ formatMoney(Math.max(0, invoice.total_minor - invoice.credited_minor), invoice.currency_code, invoice.currency_minor_unit || 2, locale) }}
                    </strong>
                </div>

                <div>
                    <label class="block text-sm font-medium">{{ t('invoices.credit_type') }}</label>
                    <select v-model="creditType" class="mt-1.5 w-full rounded-xl border border-(--ros-border) bg-white px-3.5 py-2.5 text-sm">
                        <option value="full">{{ t('invoices.credit_full') }}</option>
                        <option value="partial">{{ t('invoices.credit_partial') }}</option>
                        <option value="item">{{ t('invoices.credit_item') }}</option>
                    </select>
                </div>

                <div v-if="creditType === 'partial'">
                    <label class="block text-sm font-medium">{{ t('invoices.credit_amount') }}</label>
                    <input v-model.number="amountMinor" type="number" min="1" required class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2.5 font-mono text-sm" />
                </div>

                <div v-if="creditType === 'item'" class="space-y-2">
                    <div
                        v-for="item in invoice.items || []"
                        :key="item.id"
                        class="flex items-center justify-between gap-3 rounded-xl border border-(--ros-border) px-3.5 py-2.5 text-sm"
                    >
                        <span>{{ pickLocalized(item.product_name, locale) }} ({{ t('invoices.max_qty', { qty: item.quantity - item.credited_quantity }) }})</span>
                        <input
                            v-model.number="selectedQty[item.id]"
                            type="number"
                            min="0"
                            :max="item.quantity - item.credited_quantity"
                            class="w-20 rounded-lg border border-(--ros-border) px-2 py-1 text-center font-mono text-sm"
                        />
                    </div>
                </div>

                <div>
                    <label class="block text-sm font-medium">{{ t('invoices.credit_reason') }}</label>
                    <textarea v-model="reason" rows="3" required minlength="3" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2.5 text-sm" />
                </div>

                <button
                    type="submit"
                    :disabled="submitting"
                    class="w-full rounded-xl bg-red-600 px-5 py-2.5 text-sm font-semibold text-white hover:bg-red-700 disabled:opacity-50"
                >
                    {{ t('invoices.issue_credit_note') }}
                </button>
            </form>
        </div>
    </RestaurantLayout>
</template>
