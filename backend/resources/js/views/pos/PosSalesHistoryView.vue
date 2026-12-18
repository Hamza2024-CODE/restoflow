<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { CreditCard, Receipt, RotateCcw } from 'lucide-vue-next';
import { formatPosMinor, posService, type PosPaymentInput, type PosReceiptPayload } from '@/services/posService';
import PosNavBar from '@/components/pos/PosNavBar.vue';
import PosReceiptPreview from '@/components/pos/PosReceiptPreview.vue';
import PosPaymentDialog from '@/components/pos/PosPaymentDialog.vue';

const { t } = useI18n();
const darkMode = ref(localStorage.getItem('ros_pos_dark_mode') === 'true');
const orders = ref<any[]>([]);
const dailyReport = ref<any>(null);
const receipt = ref<PosReceiptPayload | null>(null);
const collectOrder = ref<any | null>(null);
const collectSubmitting = ref(false);
const errorMessage = ref('');
const refundOrderTarget = ref<any | null>(null);
const refundAmountMinor = ref(0);
const refundReason = ref('');

function toggleTheme(): void {
    darkMode.value = !darkMode.value;
    localStorage.setItem('ros_pos_dark_mode', darkMode.value ? 'true' : 'false');
}

async function loadAll(): Promise<void> {
    try {
        const [ordersRes, repRes] = await Promise.all([
            posService.listOrders(),
            posService.getDailyReport().catch(() => null),
        ]);
        orders.value = ordersRes.data || [];
        dailyReport.value = repRes;
    } catch (err: any) {
        errorMessage.value = err?.response?.data?.message || 'Unable to load POS sales history.';
    }
}

async function viewReceipt(orderUuid: string): Promise<void> {
    const res = await posService.getOrder(orderUuid);
    receipt.value = res.receipt;
}

async function submitCollect(payments: PosPaymentInput[]): Promise<void> {
    if (!collectOrder.value) return;
    collectSubmitting.value = true;
    errorMessage.value = '';
    try {
        const res = await posService.collectPayment(collectOrder.value.uuid, { payments });
        collectOrder.value = null;
        receipt.value = res.receipt;
        await loadAll();
    } catch (err: any) {
        errorMessage.value = err?.response?.data?.message || 'Unable to collect payment.';
    } finally {
        collectSubmitting.value = false;
    }
}

async function submitQuickRefund(): Promise<void> {
    if (!refundOrderTarget.value || !refundReason.value.trim()) return;
    try {
        await posService.createRefund(refundOrderTarget.value.uuid, {
            refund_type: refundAmountMinor.value > 0 ? 'partial' : 'full',
            amount_minor: refundAmountMinor.value > 0 ? refundAmountMinor.value : undefined,
            reason: refundReason.value.trim(),
        });
        refundOrderTarget.value = null;
        refundReason.value = '';
        await loadAll();
    } catch (err: any) {
        errorMessage.value = err?.response?.data?.message || 'Unable to process refund.';
    }
}

onMounted(loadAll);
</script>

<template>
    <div class="min-h-screen transition-colors" :class="darkMode ? 'dark bg-[#0F172A] text-slate-100' : 'bg-[#F8FAFC] text-[#0F172A]'">
        <PosNavBar :dark-mode="darkMode" @toggle-theme="toggleTheme" />

        <main class="mx-auto max-w-6xl space-y-5 px-4 py-6 lg:px-6">
            <div v-if="errorMessage" role="alert" class="rounded-xl border border-red-500/45 bg-red-600/15 px-4 py-3 text-xs font-semibold text-red-500">
                {{ errorMessage }}
            </div>

            <!-- Daily Summary KPIs -->
            <section v-if="dailyReport" class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                <div class="rounded-xl border p-4" :class="darkMode ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                    <p class="text-[11px] font-bold uppercase opacity-70">{{ t('pos.orders_count') }}</p>
                    <p class="mt-1 text-2xl font-extrabold">{{ dailyReport.summary.orders_count }}</p>
                </div>
                <div class="rounded-xl border p-4" :class="darkMode ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                    <p class="text-[11px] font-bold uppercase opacity-70">{{ t('pos.gross_sales') }}</p>
                    <p class="mt-1 font-mono text-xl font-extrabold">{{ formatPosMinor(dailyReport.summary.gross_sales_minor, dailyReport.currency_code) }}</p>
                </div>
                <div class="rounded-xl border p-4" :class="darkMode ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                    <p class="text-[11px] font-bold uppercase opacity-70">{{ t('pos.refunds_total') }}</p>
                    <p class="mt-1 font-mono text-xl font-extrabold text-red-500">{{ formatPosMinor(dailyReport.summary.refunds_minor, dailyReport.currency_code) }}</p>
                </div>
                <div class="rounded-xl border p-4" :class="darkMode ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                    <p class="text-[11px] font-bold uppercase opacity-70">{{ t('pos.net_sales') }}</p>
                    <p class="mt-1 font-mono text-xl font-extrabold text-emerald-500">{{ formatPosMinor(dailyReport.summary.net_sales_minor, dailyReport.currency_code) }}</p>
                </div>
            </section>

            <!-- Orders Ledger Table -->
            <section class="overflow-x-auto rounded-2xl border p-4" :class="darkMode ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                <table class="w-full text-xs">
                    <thead class="border-b opacity-75" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
                        <tr>
                            <th class="py-2.5 text-start">{{ t('orders.order_number') }}</th>
                            <th class="py-2.5 text-start">{{ t('orders.customer') }}</th>
                            <th class="py-2.5 text-start">{{ t('orders.status') }}</th>
                            <th class="py-2.5 text-end">{{ t('pos.total') }}</th>
                            <th class="py-2.5 text-end">{{ t('pos.paid_amount') }}</th>
                            <th class="py-2.5 text-end">{{ t('common.actions') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="o in orders" :key="o.uuid" class="border-b last:border-0" :class="darkMode ? 'border-slate-800/70' : 'border-slate-100'">
                            <td class="py-3 font-mono font-bold">#{{ o.order_number }}</td>
                            <td class="py-3">{{ o.customer_name }} <span v-if="o.table_label_snapshot" class="opacity-65">({{ o.table_label_snapshot }})</span></td>
                            <td class="py-3 uppercase font-bold">{{ o.payment_status }} · {{ o.status }}</td>
                            <td class="py-3 text-end font-mono font-bold">{{ formatPosMinor(o.total_minor, o.currency_code) }}</td>
                            <td class="py-3 text-end font-mono">{{ formatPosMinor(o.paid_minor, o.currency_code) }}</td>
                            <td class="py-3 text-end space-x-2">
                                <button type="button" class="inline-flex items-center gap-1 rounded-lg border px-2 py-1 font-semibold" @click="viewReceipt(o.uuid)">
                                    <Receipt class="h-3 w-3" />
                                    <span>{{ t('pos.receipt_title') }}</span>
                                </button>
                                <button
                                    v-if="o.total_minor > o.paid_minor"
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-2 py-1 font-bold text-white"
                                    @click="collectOrder = o"
                                >
                                    <CreditCard class="h-3 w-3" />
                                    <span>{{ t('pos.collect_balance') }}</span>
                                </button>
                                <button
                                    v-if="o.paid_minor > o.refunded_minor"
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg border border-red-500/40 px-2 py-1 font-semibold text-red-500"
                                    @click="refundOrderTarget = o; refundAmountMinor = o.paid_minor - o.refunded_minor"
                                >
                                    <RotateCcw class="h-3 w-3" />
                                    <span>{{ t('pos.refund_request') }}</span>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </main>

        <PosPaymentDialog
            :open="Boolean(collectOrder)"
            :order-number="collectOrder?.order_number || ''"
            :remaining-minor="collectOrder ? Math.max(0, collectOrder.total_minor - collectOrder.paid_minor) : 0"
            :allow-partial-payment="true"
            :currency-code="collectOrder?.currency_code || 'DZD'"
            :currency-minor-unit="2"
            :dark-mode="darkMode"
            :submitting="collectSubmitting"
            @close="collectOrder = null"
            @submit="submitCollect"
        />

        <!-- Quick Refund Dialog -->
        <div v-if="refundOrderTarget" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 p-4" role="dialog" aria-modal="true">
            <div class="w-full max-w-md rounded-2xl border p-5 shadow-xl" :class="darkMode ? 'border-slate-800 bg-slate-900 text-white' : 'border-slate-200 bg-white'">
                <h3 class="text-base font-extrabold">{{ t('pos.refund_request') }} #{{ refundOrderTarget.order_number }}</h3>
                <div class="mt-3 space-y-3 text-xs">
                    <input v-model.number="refundAmountMinor" type="number" min="1" class="w-full rounded-xl border px-3 py-2 font-mono" :class="darkMode ? 'border-slate-700 bg-slate-950' : 'border-slate-300'" />
                    <textarea v-model="refundReason" rows="2" :placeholder="t('pos.refund_reason')" class="w-full rounded-xl border px-3 py-2" :class="darkMode ? 'border-slate-700 bg-slate-950' : 'border-slate-300'" />
                </div>
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="rounded-xl border px-3 py-2 text-xs font-semibold" @click="refundOrderTarget = null">{{ t('pos.close_dialog') }}</button>
                    <button type="button" class="rounded-xl bg-red-600 px-4 py-2 text-xs font-bold text-white" @click="submitQuickRefund">{{ t('pos.refund_request') }}</button>
                </div>
            </div>
        </div>

        <PosReceiptPreview :receipt="receipt" :dark-mode="darkMode" @close="receipt = null" />
    </div>
</template>
