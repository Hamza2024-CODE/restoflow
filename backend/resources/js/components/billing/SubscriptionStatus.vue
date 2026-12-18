<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { AlertTriangle, CheckCircle2, Clock, PauseCircle, XCircle } from 'lucide-vue-next';
import type { SubscriptionRecord } from '@/services/billingService';

const props = defineProps<{
    status: SubscriptionRecord['status'] | string;
}>();

const { t } = useI18n();

const config = computed(() => {
    switch (props.status) {
        case 'active':
        case 'approved':
            return { label: t('billing.status_active'), icon: CheckCircle2, classes: 'bg-emerald-50 text-emerald-700 border-emerald-200' };
        case 'trial':
            return { label: t('billing.status_trial'), icon: Clock, classes: 'bg-cyan-50 text-cyan-700 border-cyan-200' };
        case 'past_due':
            return { label: t('billing.status_past_due'), icon: AlertTriangle, classes: 'bg-amber-50 text-amber-800 border-amber-200' };
        case 'grace_period':
            return { label: t('billing.status_grace_period'), icon: AlertTriangle, classes: 'bg-orange-50 text-orange-800 border-orange-200' };
        case 'suspended':
            return { label: t('billing.status_suspended'), icon: PauseCircle, classes: 'bg-red-50 text-red-700 border-red-200' };
        case 'cancelled':
        case 'expired':
            return { label: t('billing.status_cancelled'), icon: XCircle, classes: 'bg-slate-100 text-slate-700 border-slate-200' };
        default:
            return { label: t('billing.status_pending'), icon: Clock, classes: 'bg-violet-50 text-violet-700 border-violet-200' };
    }
});
</script>

<template>
    <span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-xs font-semibold" :class="config.classes">
        <component :is="config.icon" class="h-3.5 w-3.5 shrink-0" />
        <span>{{ config.label }}</span>
    </span>
</template>
