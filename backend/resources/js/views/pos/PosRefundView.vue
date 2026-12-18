<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { CheckCircle2, RotateCcw } from 'lucide-vue-next';
import { formatPosMinor, posService } from '@/services/posService';
import { useAuthStore } from '@/stores/auth';
import PosNavBar from '@/components/pos/PosNavBar.vue';

const { t } = useI18n();
const auth = useAuthStore();
const darkMode = ref(localStorage.getItem('ros_pos_dark_mode') === 'true');
const refunds = ref<any[]>([]);
const errorMessage = ref('');

const canApprove = computed(() => auth.tenantPermissions.includes('pos.refunds.approve'));

function toggleTheme(): void {
    darkMode.value = !darkMode.value;
    localStorage.setItem('ros_pos_dark_mode', darkMode.value ? 'true' : 'false');
}

async function loadRefunds(): Promise<void> {
    try {
        refunds.value = await posService.listRefunds();
    } catch (err: any) {
        errorMessage.value = err?.response?.data?.message || 'Unable to load refunds.';
    }
}

async function approve(refundUuid: string): Promise<void> {
    errorMessage.value = '';
    try {
        await posService.approveRefund(refundUuid);
        await loadRefunds();
    } catch (err: any) {
        errorMessage.value = err?.response?.data?.message || 'Unable to approve refund.';
    }
}

onMounted(loadRefunds);
</script>

<template>
    <div class="min-h-screen transition-colors" :class="darkMode ? 'dark bg-[#0F172A] text-slate-100' : 'bg-[#F8FAFC] text-[#0F172A]'">
        <PosNavBar :dark-mode="darkMode" @toggle-theme="toggleTheme" />

        <main class="mx-auto max-w-6xl space-y-5 px-4 py-6 lg:px-6">
            <h2 class="flex items-center gap-2 text-lg font-extrabold">
                <RotateCcw class="h-5 w-5 text-(--ros-primary)" />
                <span>{{ t('pos.refund_title') }}</span>
            </h2>

            <div v-if="errorMessage" role="alert" class="rounded-xl border border-red-500/45 bg-red-600/15 px-4 py-3 text-xs font-semibold text-red-500">
                {{ errorMessage }}
            </div>

            <section class="overflow-x-auto rounded-2xl border p-4" :class="darkMode ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                <table class="w-full text-xs">
                    <thead class="border-b opacity-75" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
                        <tr>
                            <th class="py-2.5 text-start">{{ t('pos.refund_num') }}</th>
                            <th class="py-2.5 text-start">{{ t('orders.order_number') }}</th>
                            <th class="py-2.5 text-start">{{ t('pos.refund_reason') }}</th>
                            <th class="py-2.5 text-start">{{ t('orders.status') }}</th>
                            <th class="py-2.5 text-end">{{ t('pos.movement_amount') }}</th>
                            <th class="py-2.5 text-end">{{ t('common.action') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="rf in refunds" :key="rf.uuid" class="border-b last:border-0" :class="darkMode ? 'border-slate-800/70' : 'border-slate-100'">
                            <td class="py-3 font-mono font-bold">{{ rf.refund_number }}</td>
                            <td class="py-3 font-mono">#{{ rf.order?.order_number }}</td>
                            <td class="py-3">{{ rf.reason }}</td>
                            <td class="py-3">
                                <span
                                    class="rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                                    :class="rf.status === 'completed' ? 'bg-emerald-500/15 text-emerald-500' : 'bg-amber-500/15 text-amber-500'"
                                >
                                    {{ rf.status === 'completed' ? t('pos.refund_completed') : t('pos.refund_pending') }}
                                </span>
                            </td>
                            <td class="py-3 text-end font-mono font-bold text-red-500">
                                {{ formatPosMinor(rf.amount_minor, rf.currency_code) }}
                            </td>
                            <td class="py-3 text-end">
                                <button
                                    v-if="rf.status === 'pending_approval' && canApprove"
                                    type="button"
                                    class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white"
                                    @click="approve(rf.uuid)"
                                >
                                    <CheckCircle2 class="h-3.5 w-3.5" />
                                    <span>{{ t('pos.refund_approve') }}</span>
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </section>
        </main>
    </div>
</template>
