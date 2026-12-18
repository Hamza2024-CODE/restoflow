<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { CreditCard, History, Layers, ShieldAlert } from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import SubscriptionStatus from '@/components/billing/SubscriptionStatus.vue';
import { cancelSubscription, fetchBillingOverview, type BillingOverviewPayload } from '@/services/billingService';
import { formatMoney, pickLocalized } from '@/services/invoiceService';

const { t, locale } = useI18n();
const overview = ref<BillingOverviewPayload | null>(null);
const loading = ref(true);
const errorMsg = ref('');

async function load(): Promise<void> {
    loading.value = true;
    errorMsg.value = '';
    try {
        overview.value = await fetchBillingOverview();
    } catch {
        errorMsg.value = 'Unable to load subscription billing overview.';
    } finally {
        loading.value = false;
    }
}

async function handleCancelAutoRenew(): Promise<void> {
    await cancelSubscription({ immediate: false, reason: 'Disabled via restaurant billing portal' });
    await load();
}

onMounted(load);
</script>

<template>
    <RestaurantLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-center justify-between gap-4">
                <div>
                    <h1 class="flex items-center gap-2 text-2xl font-bold text-(--ros-text-primary)">
                        <CreditCard class="h-6 w-6 text-(--ros-primary)" />
                        {{ t('billing.title') }}
                    </h1>
                    <p class="mt-1 text-sm text-(--ros-text-secondary)">{{ t('billing.subtitle') }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <RouterLink to="/restaurant/billing/plans" class="inline-flex items-center gap-1.5 rounded-xl bg-(--ros-primary) px-4 py-2 text-sm font-semibold text-white hover:opacity-90">
                        <Layers class="h-4 w-4" />
                        {{ t('billing.plans_tab') }}
                    </RouterLink>
                    <RouterLink to="/restaurant/billing/history" class="inline-flex items-center gap-1.5 rounded-xl border border-(--ros-border) bg-white px-4 py-2 text-sm font-medium hover:border-(--ros-primary)">
                        <History class="h-4 w-4" />
                        {{ t('billing.history_tab') }}
                    </RouterLink>
                </div>
            </div>

            <div class="flex items-center gap-2 rounded-xl border border-cyan-200 bg-cyan-50 px-4 py-2.5 text-xs text-cyan-900">
                <ShieldAlert class="h-4 w-4 shrink-0" />
                <span>{{ t('billing.separate_domain_note') }}</span>
            </div>

            <p v-if="errorMsg" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ errorMsg }}</p>
            <SkeletonLoader v-else-if="loading" variant="kpis" :count="4" />

            <template v-else-if="overview">
                <section v-if="overview.subscription" class="rounded-2xl border border-(--ros-border) bg-white p-6">
                    <div class="flex flex-wrap items-start justify-between gap-4">
                        <div>
                            <p class="text-xs font-medium text-(--ros-text-secondary)">{{ t('billing.current_plan') }}</p>
                            <h2 class="mt-1 text-xl font-bold text-(--ros-text-primary)">
                                {{ pickLocalized(overview.subscription.plan?.name, locale) || overview.subscription.plan?.code }}
                            </h2>
                            <p class="mt-1 font-mono text-sm text-(--ros-text-secondary)">
                                {{ formatMoney(overview.subscription.price_minor, overview.subscription.currency_code, 2, locale) }} / {{ overview.subscription.billing_cycle }}
                            </p>
                        </div>
                        <SubscriptionStatus :status="overview.subscription.status" />
                    </div>

                    <div class="mt-5 grid gap-4 sm:grid-cols-3 text-sm">
                        <div class="rounded-xl bg-(--ros-bg-light) p-3.5">
                            <p class="text-xs text-(--ros-text-secondary)">{{ t('billing.next_billing') }}</p>
                            <p class="mt-1 font-mono font-semibold">{{ overview.subscription.next_billing_at?.slice(0, 10) || '-' }}</p>
                        </div>
                        <div class="rounded-xl bg-(--ros-bg-light) p-3.5">
                            <p class="text-xs text-(--ros-text-secondary)">{{ t('billing.grace_ends') }}</p>
                            <p class="mt-1 font-mono font-semibold">{{ overview.subscription.grace_ends_at?.slice(0, 10) || '-' }}</p>
                        </div>
                        <div class="rounded-xl bg-(--ros-bg-light) p-3.5">
                            <p class="text-xs text-(--ros-text-secondary)">{{ t('billing.pending_change') }}</p>
                            <p class="mt-1 font-semibold">
                                {{ overview.subscription.pending_plan ? pickLocalized(overview.subscription.pending_plan.name, locale) : '-' }}
                            </p>
                        </div>
                    </div>

                    <div v-if="overview.subscription.auto_renew" class="mt-5">
                        <button
                            type="button"
                            class="rounded-xl border border-red-200 bg-red-50 px-4 py-2 text-xs font-semibold text-red-700 hover:bg-red-100"
                            @click="handleCancelAutoRenew"
                        >
                            {{ t('billing.cancel_auto_renew') }}
                        </button>
                    </div>
                </section>

                <section class="rounded-2xl border border-(--ros-border) bg-white p-6">
                    <h2 class="text-base font-bold text-(--ros-text-primary)">{{ t('billing.usage_limits') }}</h2>
                    <div class="mt-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
                        <div class="rounded-xl border border-(--ros-border) p-4">
                            <p class="text-xs text-(--ros-text-secondary)">{{ t('billing.menus') }}</p>
                            <p class="mt-1 font-mono text-lg font-bold">{{ overview.usage.menus }} / {{ overview.limits.max_menus }}</p>
                        </div>
                        <div class="rounded-xl border border-(--ros-border) p-4">
                            <p class="text-xs text-(--ros-text-secondary)">{{ t('billing.products') }}</p>
                            <p class="mt-1 font-mono text-lg font-bold">{{ overview.usage.products }} / {{ overview.limits.max_products }}</p>
                        </div>
                        <div class="rounded-xl border border-(--ros-border) p-4">
                            <p class="text-xs text-(--ros-text-secondary)">{{ t('billing.staff') }}</p>
                            <p class="mt-1 font-mono text-lg font-bold">{{ overview.usage.staff }} / {{ overview.limits.max_staff }}</p>
                        </div>
                        <div class="rounded-xl border border-(--ros-border) p-4">
                            <p class="text-xs text-(--ros-text-secondary)">{{ t('billing.tables') }}</p>
                            <p class="mt-1 font-mono text-lg font-bold">{{ overview.usage.tables }} / {{ overview.limits.max_tables }}</p>
                        </div>
                    </div>
                </section>
            </template>
        </div>
    </RestaurantLayout>
</template>
