<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { ArrowLeft, Layers } from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import PlanComparison from '@/components/billing/PlanComparison.vue';
import {
    changeSubscriptionPlan,
    fetchBillingOverview,
    fetchPlatformPlans,
    subscribeToPlan,
    type BillingCycleType,
    type GatewayCatalogEntry,
    type GatewayCode,
    type SubscriptionPlanRecord,
} from '@/services/billingService';

const { t } = useI18n();
const plans = ref<SubscriptionPlanRecord[]>([]);
const gateways = ref<GatewayCatalogEntry[]>([]);
const currentPlanId = ref<number | null>(null);
const hasSubscription = ref(false);
const cycle = ref<BillingCycleType>('monthly');
const provider = ref<GatewayCode>('sandbox_test');
const submitting = ref(false);
const feedbackMsg = ref('');
const errorMsg = ref('');

async function load(): Promise<void> {
    const [plansRes, overview] = await Promise.all([fetchPlatformPlans(), fetchBillingOverview()]);
    plans.value = plansRes.data;
    gateways.value = plansRes.gateways;
    currentPlanId.value = overview.subscription?.plan_id ?? null;
    hasSubscription.value = overview.subscription !== null;
}

async function handleSelect(plan: SubscriptionPlanRecord): Promise<void> {
    submitting.value = true;
    feedbackMsg.value = '';
    errorMsg.value = '';
    try {
        if (hasSubscription.value) {
            const res = await changeSubscriptionPlan({ plan_id: plan.id, billing_cycle: cycle.value, provider: provider.value });
            feedbackMsg.value = String(res.change_type || 'Plan change recorded.');
        } else {
            await subscribeToPlan({ plan_id: plan.id, billing_cycle: cycle.value, provider: provider.value });
            feedbackMsg.value = 'Subscription initiated successfully.';
        }
        await load();
    } catch (err: unknown) {
        const msg = (err as { response?: { data?: { message?: string } } })?.response?.data?.message;
        errorMsg.value = msg || 'Unable to process plan request.';
    } finally {
        submitting.value = false;
    }
}

function gatewayLabel(gw: GatewayCatalogEntry): string {
    if (gw.code === 'sandbox_test') return t('billing.gateway_sandbox');
    if (gw.code === 'manual_transfer') return t('billing.gateway_manual');
    return gw.status === 'pending_credentials' ? t('billing.gateway_chargily_pending') : 'Chargily Pay v2';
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

            <div class="flex flex-wrap items-center justify-between gap-4">
                <h1 class="flex items-center gap-2 text-2xl font-bold text-(--ros-text-primary)">
                    <Layers class="h-6 w-6 text-(--ros-primary)" />
                    {{ t('billing.plans_tab') }}
                </h1>

                <div class="flex flex-wrap items-center gap-3">
                    <div class="inline-flex rounded-xl border border-(--ros-border) bg-white p-1">
                        <button
                            type="button"
                            class="rounded-lg px-3 py-1.5 text-xs font-semibold"
                            :class="cycle === 'monthly' ? 'bg-(--ros-primary) text-white' : 'text-(--ros-text-secondary)'"
                            @click="cycle = 'monthly'"
                        >
                            {{ t('billing.cycle_monthly') }}
                        </button>
                        <button
                            type="button"
                            class="rounded-lg px-3 py-1.5 text-xs font-semibold"
                            :class="cycle === 'yearly' ? 'bg-(--ros-primary) text-white' : 'text-(--ros-text-secondary)'"
                            @click="cycle = 'yearly'"
                        >
                            {{ t('billing.cycle_yearly') }}
                        </button>
                    </div>

                    <select v-model="provider" class="rounded-xl border border-(--ros-border) bg-white px-3 py-2 text-xs font-medium">
                        <option
                            v-for="gw in gateways"
                            :key="gw.code"
                            :value="gw.code"
                            :disabled="gw.status === 'pending_credentials'"
                        >
                            {{ gatewayLabel(gw) }}
                        </option>
                    </select>
                </div>
            </div>

            <p v-if="feedbackMsg" class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ feedbackMsg }}</p>
            <p v-if="errorMsg" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ errorMsg }}</p>

            <PlanComparison
                :plans="plans"
                :cycle="cycle"
                :current-plan-id="currentPlanId"
                :submitting="submitting"
                @select="handleSelect"
            />
        </div>
    </RestaurantLayout>
</template>
