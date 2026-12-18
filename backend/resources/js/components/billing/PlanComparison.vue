<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { Check, Sparkles } from 'lucide-vue-next';
import { formatMoney, pickLocalized } from '@/services/invoiceService';
import type { BillingCycleType, SubscriptionPlanRecord } from '@/services/billingService';

const props = defineProps<{
    plans: SubscriptionPlanRecord[];
    cycle: BillingCycleType;
    currentPlanId?: number | null;
    submitting?: boolean;
}>();

const emit = defineEmits<{
    (e: 'select', plan: SubscriptionPlanRecord): void;
}>();

const { t, locale } = useI18n();

function priceFor(plan: SubscriptionPlanRecord): string {
    const amount = props.cycle === 'yearly' ? plan.price_yearly_minor : plan.price_monthly_minor;
    return formatMoney(amount, plan.currency_code || 'DZD', 2, locale.value);
}
</script>

<template>
    <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-4">
        <div
            v-for="plan in plans"
            :key="plan.id"
            class="flex flex-col rounded-2xl border bg-white p-5 transition"
            :class="
                plan.is_featured
                    ? 'border-(--ros-primary) ring-2 ring-(--ros-primary)/15'
                    : 'border-(--ros-border)'
            "
        >
            <div class="flex items-start justify-between gap-2">
                <div>
                    <h3 class="text-base font-bold text-(--ros-text-primary)">{{ pickLocalized(plan.name, locale) }}</h3>
                    <p class="mt-1 text-xs text-(--ros-text-secondary)">{{ pickLocalized(plan.description, locale) }}</p>
                </div>
                <span
                    v-if="plan.is_featured"
                    class="inline-flex items-center gap-1 rounded-full bg-(--ros-primary)/10 px-2.5 py-0.5 text-[11px] font-semibold text-(--ros-primary)"
                >
                    <Sparkles class="h-3 w-3" />
                    Pro
                </span>
            </div>

            <div class="mt-4 border-b border-(--ros-border) pb-4">
                <p class="font-mono text-2xl font-bold text-(--ros-text-primary)">{{ priceFor(plan) }}</p>
                <p class="text-xs text-(--ros-text-secondary)">
                    / {{ cycle === 'yearly' ? t('billing.cycle_yearly') : t('billing.cycle_monthly') }}
                </p>
            </div>

            <ul class="mt-4 flex-1 space-y-2 text-xs text-(--ros-text-secondary)">
                <li class="flex items-center gap-2"><Check class="h-3.5 w-3.5 text-emerald-600" /> {{ plan.max_menus }} {{ t('billing.menus') }}</li>
                <li class="flex items-center gap-2"><Check class="h-3.5 w-3.5 text-emerald-600" /> {{ plan.max_products }} {{ t('billing.products') }}</li>
                <li class="flex items-center gap-2"><Check class="h-3.5 w-3.5 text-emerald-600" /> {{ plan.max_staff }} {{ t('billing.staff') }}</li>
                <li class="flex items-center gap-2"><Check class="h-3.5 w-3.5 text-emerald-600" /> {{ plan.max_tables }} {{ t('billing.tables') }}</li>
            </ul>

            <button
                type="button"
                class="mt-5 w-full rounded-xl px-4 py-2.5 text-sm font-semibold transition disabled:opacity-50"
                :class="
                    currentPlanId === plan.id
                        ? 'border border-(--ros-border) bg-(--ros-bg-light) text-(--ros-text-secondary)'
                        : 'bg-(--ros-primary) text-white hover:opacity-90'
                "
                :disabled="submitting || currentPlanId === plan.id"
                @click="emit('select', plan)"
            >
                {{ currentPlanId === plan.id ? t('billing.current_plan') : t('billing.select_plan') }}
            </button>
        </div>
    </div>
</template>
