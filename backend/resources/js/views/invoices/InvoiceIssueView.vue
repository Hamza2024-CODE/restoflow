<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { FilePlus2 } from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import InvoiceFormatSelector from '@/components/invoices/InvoiceFormatSelector.vue';
import { issueInvoice, type InvoiceFormat, type InvoiceType } from '@/services/invoiceService';

const router = useRouter();
const { t, locale } = useI18n();

const orderIdentifier = ref('');
const invoiceType = ref<InvoiceType>('commercial_invoice');
const formatTemplate = ref<InvoiceFormat>('a4');
const customerTaxId = ref('');
const customerAddress = ref('');
const submitting = ref(false);
const errorMsg = ref('');

async function handleSubmit(): Promise<void> {
    const trimmed = orderIdentifier.value.trim();
    if (!trimmed) {
        errorMsg.value = t('invoices.order_required');
        return;
    }

    submitting.value = true;
    errorMsg.value = '';
    try {
        const isNumeric = /^\d+$/.test(trimmed);
        const created = await issueInvoice({
            ...(isNumeric ? { order_id: Number(trimmed) } : { order_uuid: trimmed }),
            invoice_type: invoiceType.value,
            format_template: formatTemplate.value,
            locale: locale.value,
            customer_tax_id: customerTaxId.value.trim() || undefined,
            customer_address: customerAddress.value.trim() || undefined,
        });
        await router.push(`/restaurant/invoices/${created.uuid}`);
    } catch (err: unknown) {
        const msg = (err as { response?: { data?: { message?: string } } })?.response?.data?.message;
        errorMsg.value = msg || t('invoices.issue_failed');
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <RestaurantLayout>
        <div class="mx-auto max-w-2xl space-y-6">
            <div>
                <h1 class="flex items-center gap-2 text-2xl font-bold text-(--ros-text-primary)">
                    <FilePlus2 class="h-6 w-6 text-(--ros-primary)" />
                    {{ t('invoices.issue_title') }}
                </h1>
                <p class="mt-1 text-sm text-(--ros-text-secondary)">{{ t('invoices.template_notice') }}</p>
            </div>

            <form class="space-y-5 rounded-2xl border border-(--ros-border) bg-white p-6" @submit.prevent="handleSubmit">
                <p v-if="errorMsg" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ errorMsg }}</p>

                <div>
                    <label class="block text-sm font-medium text-(--ros-text-primary)">{{ t('invoices.order_id') }}</label>
                    <input
                        v-model="orderIdentifier"
                        type="text"
                        required
                        class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2.5 text-sm font-mono focus:border-(--ros-primary) focus:outline-none"
                    />
                </div>

                <div>
                    <label class="block text-sm font-medium text-(--ros-text-primary)">{{ t('invoices.type') }}</label>
                    <select
                        v-model="invoiceType"
                        class="mt-1.5 w-full rounded-xl border border-(--ros-border) bg-white px-3.5 py-2.5 text-sm"
                    >
                        <option value="commercial_invoice">{{ t('invoices.type_commercial') }}</option>
                        <option value="simplified_receipt">{{ t('invoices.type_receipt') }}</option>
                    </select>
                </div>

                <div>
                    <label class="mb-2 block text-sm font-medium text-(--ros-text-primary)">{{ t('invoices.format_label') }}</label>
                    <InvoiceFormatSelector v-model="formatTemplate" />
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-sm font-medium text-(--ros-text-primary)">{{ t('invoices.customer_tax_id') }}</label>
                        <input v-model="customerTaxId" type="text" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm" />
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-(--ros-text-primary)">{{ t('invoices.customer_address') }}</label>
                        <input v-model="customerAddress" type="text" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm" />
                    </div>
                </div>

                <button
                    type="submit"
                    :disabled="submitting"
                    class="w-full rounded-xl bg-(--ros-primary) px-5 py-2.5 text-sm font-semibold text-white hover:opacity-90 disabled:opacity-50"
                >
                    {{ t('invoices.issue_new') }}
                </button>
            </form>
        </div>
    </RestaurantLayout>
</template>
