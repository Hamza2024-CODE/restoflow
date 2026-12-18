<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const loading = ref(true);
const billing = ref<any>(null);
const tickets = ref<any[]>([]);
const message = ref<string | null>(null);
const error = ref<string | null>(null);

const paymentForm = reactive({
    subscription_id: '',
    amount_minor: 390000,
    payment_method: 'ccp_baridimob',
    reference_number: '',
    notes: '',
});

const ticketForm = reactive({
    subject: '',
    category: 'technical',
    priority: 'medium',
    message: '',
});

async function load(): Promise<void> {
    loading.value = true;
    try {
        const [bRes, tRes] = await Promise.all([
            api.get('/restaurant/subscription'),
            api.get('/restaurant/support/tickets'),
        ]);
        billing.value = bRes.data;
        tickets.value = tRes.data.data;
        if (!paymentForm.subscription_id && bRes.data.subscriptions?.length > 0) {
            paymentForm.subscription_id = String(bRes.data.subscriptions[0].id);
        }
    } finally {
        loading.value = false;
    }
}

async function submitPayment(): Promise<void> {
    error.value = null;
    try {
        await api.post('/restaurant/subscription/payments', {
            ...paymentForm,
            subscription_id: Number(paymentForm.subscription_id),
            amount_minor: Number(paymentForm.amount_minor),
        });
        paymentForm.reference_number = '';
        message.value = t('rest.billing_support.payment_submitted');
        await load();
    } catch (err: any) {
        error.value = err?.response?.data?.message || t('rest.billing_support.payment_error');
    }
}

async function openTicket(): Promise<void> {
    error.value = null;
    try {
        await api.post('/restaurant/support/tickets', ticketForm);
        ticketForm.subject = '';
        ticketForm.message = '';
        message.value = t('rest.billing_support.ticket_submitted');
        await load();
    } catch (err: any) {
        error.value = err?.response?.data?.message || t('rest.billing_support.ticket_error');
    }
}

onMounted(load);
</script>

<template>
    <RestaurantLayout v-slot="{ darkTheme }">
        <h2 class="text-xl font-bold">{{ t('rest.nav.billing') }}</h2>
        <div v-if="message" class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2 text-xs text-emerald-800">{{ message }}</div>
        <div v-if="error" class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-2 text-xs text-red-800">{{ error }}</div>

        <SkeletonLoader v-if="loading" variant="detail" class="mt-6" :dark="darkTheme" />

        <div v-else class="mt-6 grid gap-6 lg:grid-cols-2">
            <form v-if="billing" class="space-y-3 rounded-3xl p-6 text-xs" :class="darkTheme ? 'border border-slate-800 bg-slate-900/90' : 'ros-glass'" @submit.prevent="submitPayment">
                <h3 class="text-sm font-bold">{{ t('rest.billing_support.manual_payment_title') }}</h3>
                <select v-model="paymentForm.subscription_id" class="w-full rounded-xl border border-(--ros-border) px-3 py-2" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'">
                    <option v-for="s in billing.subscriptions" :key="s.id" :value="s.id">{{ s.plan?.code }} ({{ s.status }})</option>
                </select>
                <div class="grid grid-cols-2 gap-2">
                    <input v-model="paymentForm.amount_minor" type="number" required min="1" class="rounded-xl border border-(--ros-border) px-3 py-2 tabular-nums" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    <select v-model="paymentForm.payment_method" class="rounded-xl border border-(--ros-border) px-3 py-2" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'">
                        <option value="ccp_baridimob">{{ t('rest.billing_support.ccp_baridimob') }}</option>
                        <option value="manual_transfer">{{ t('rest.billing_support.bank_transfer') }}</option>
                        <option value="cash">{{ t('rest.billing_support.cash') }}</option>
                    </select>
                </div>
                <input v-model="paymentForm.reference_number" type="text" required :placeholder="t('rest.billing_support.reference_placeholder')" class="w-full rounded-xl border border-(--ros-border) px-3 py-2" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                <button type="submit" class="rounded-xl bg-(--ros-primary) px-4 py-2 font-semibold text-white">{{ t('rest.billing_support.submit_payment_proof') }}</button>

                <div class="border-t border-(--ros-border) pt-3">
                    <p class="font-semibold">{{ t('rest.billing_support.payment_history') }}</p>
                    <p v-if="!billing.payments?.length" class="mt-1 text-(--ros-text-secondary)">{{ t('rest.empty_state') }}</p>
                    <div v-for="p in billing.payments" :key="p.id" class="mt-1.5 flex justify-between font-mono text-[11px] tabular-nums">
                        <span>{{ p.reference_number }}</span>
                        <span>{{ p.status }}</span>
                    </div>
                </div>
            </form>

            <div class="space-y-4">
                <form class="space-y-3 rounded-3xl p-6 text-xs" :class="darkTheme ? 'border border-slate-800 bg-slate-900/90' : 'ros-glass'" @submit.prevent="openTicket">
                    <h3 class="text-sm font-bold">{{ t('rest.billing_support.open_ticket_title') }}</h3>
                    <input v-model="ticketForm.subject" type="text" required :placeholder="t('rest.billing_support.subject_placeholder')" class="w-full rounded-xl border border-(--ros-border) px-3 py-2" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    <textarea v-model="ticketForm.message" rows="3" required minlength="10" :placeholder="t('rest.billing_support.describe_request')" class="w-full rounded-xl border border-(--ros-border) px-3 py-2" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    <button type="submit" class="rounded-xl bg-(--ros-bg-dark) px-4 py-2 font-semibold text-white">{{ t('rest.billing_support.submit_ticket') }}</button>
                </form>

                <div v-if="tickets.length === 0" class="rounded-3xl p-5 text-center text-xs text-(--ros-text-secondary)" :class="darkTheme ? 'border border-slate-800 bg-slate-900/90' : 'ros-glass'">
                    {{ t('rest.empty_state') }}
                </div>
                <div v-for="tkt in tickets" :key="tkt.id" class="rounded-3xl p-5 text-xs" :class="darkTheme ? 'border border-slate-800 bg-slate-900/90' : 'ros-glass'">
                    <div class="flex justify-between font-mono">
                        <span class="font-bold text-(--ros-primary)">{{ tkt.ticket_number }}</span>
                        <span>{{ tkt.status }}</span>
                    </div>
                    <p class="mt-1 font-bold">{{ tkt.subject }}</p>
                    <div v-for="msg in tkt.messages" :key="msg.id" class="mt-2 rounded-lg p-2" :class="darkTheme ? 'bg-slate-800/80 text-slate-200' : 'bg-slate-100/80 text-(--ros-text-primary)'">
                        <span class="font-semibold">{{ msg.sender?.name }}:</span> {{ msg.body }}
                    </div>
                </div>
            </div>
        </div>
    </RestaurantLayout>
</template>
