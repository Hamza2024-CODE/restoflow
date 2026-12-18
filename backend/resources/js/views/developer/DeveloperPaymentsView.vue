<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { CheckCircle2, XCircle } from 'lucide-vue-next';
import DeveloperLayout from '@/components/DeveloperLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const loading = ref(true);
const payments = ref<any[]>([]);
const message = ref<string | null>(null);

async function load(): Promise<void> {
    loading.value = true;
    try {
        const { data } = await api.get('/developer/payments');
        payments.value = data.data;
    } finally {
        loading.value = false;
    }
}

async function verify(id: number): Promise<void> {
    await api.post(`/developer/payments/${id}/verify`);
    message.value = t('dev.payments_view.verified_msg');
    await load();
}

async function reject(id: number): Promise<void> {
    await api.post(`/developer/payments/${id}/reject`, { reason: 'Payment reference could not be verified.' });
    message.value = t('dev.payments_view.rejected_msg');
    await load();
}

onMounted(load);
</script>

<template>
    <DeveloperLayout>
        <h2 class="text-2xl font-bold text-(--ros-text-primary)">{{ t('dev.nav.payments') }}</h2>
        <div v-if="message" class="mt-4 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs font-medium text-emerald-800">{{ message }}</div>

        <div class="mt-6">
            <SkeletonLoader v-if="loading" variant="table" :count="5" />
            <div v-else class="ros-glass overflow-x-auto rounded-3xl">
                <table class="min-w-full divide-y divide-(--ros-border) text-xs">
                    <thead class="bg-white/60 text-(--ros-text-secondary)">
                        <tr>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.payments_view.col_restaurant') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.payments_view.col_plan') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.payments_view.col_reference') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.payments_view.col_amount') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.payments_view.col_status') }}</th>
                            <th class="px-4 py-3 text-end font-semibold">{{ t('dev.payments_view.col_action') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-(--ros-border)">
                        <tr v-for="p in payments" :key="p.id">
                            <td class="px-4 py-3 font-semibold">{{ p.restaurant?.name }}</td>
                            <td class="px-4 py-3 font-mono">{{ p.subscription?.plan?.code }}</td>
                            <td class="px-4 py-3 font-mono">{{ p.reference_number || p.gateway_transaction_id || '-' }}</td>
                            <td class="px-4 py-3 font-mono tabular-nums">{{ (p.amount_minor / 100).toFixed(2) }} {{ p.currency_code }}</td>
                            <td class="px-4 py-3 font-mono">{{ p.status }}</td>
                            <td class="px-4 py-3 text-end">
                                <div v-if="p.status === 'submitted' || p.status === 'pending'" class="inline-flex gap-1.5">
                                    <button type="button" class="inline-flex items-center gap-1 rounded-xl bg-(--ros-success) px-2.5 py-1.5 font-semibold text-white" @click="verify(p.id)">
                                        <CheckCircle2 class="h-3.5 w-3.5" />
                                        <span>{{ t('dev.actions.verify_payment') }}</span>
                                    </button>
                                    <button type="button" class="inline-flex items-center gap-1 rounded-xl bg-(--ros-danger) px-2.5 py-1.5 font-semibold text-white" @click="reject(p.id)">
                                        <XCircle class="h-3.5 w-3.5" />
                                        <span>{{ t('dev.actions.reject') }}</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </DeveloperLayout>
</template>
