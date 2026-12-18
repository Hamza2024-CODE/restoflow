<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { Check, Sparkles } from 'lucide-vue-next';
import PublicLayout from '@/components/PublicLayout.vue';
import DeveloperProfileCard from '@/components/DeveloperProfileCard.vue';
import { api } from '@/services/api';
import type { LocaleCode, PlanSummary } from '@/types';

const { t, locale } = useI18n();
const plans = ref<PlanSummary[]>([]);
const billingCycle = ref<'monthly' | 'yearly'>('monthly');

function pickLocalized(map: Record<string, string | undefined> | undefined): string {
    if (!map) return '';
    const loc = locale.value as LocaleCode;
    return map[loc] || map.en || map.fr || map.ar || '';
}

onMounted(async () => {
    const { data } = await api.get<{ data: PlanSummary[] }>('/public/plans');
    plans.value = data.data;
});
</script>

<template>
    <PublicLayout>
        <section class="w-full px-6 pt-28 pb-16 sm:px-10 lg:px-16">
            <div class="flex flex-wrap items-end justify-between gap-4">
                <div>
                    <h1 class="text-3xl font-bold tracking-tight text-(--ros-text-primary) sm:text-5xl">{{ t('home.plans_heading') }}</h1>
                    <p class="mt-2 text-sm text-(--ros-text-secondary)">{{ t('public.features_subtitle') }}</p>
                </div>
                <div class="inline-flex rounded-full border border-(--ros-border) bg-white p-1">
                    <button
                        type="button"
                        class="rounded-full px-5 py-2 text-xs font-semibold transition"
                        :class="billingCycle === 'monthly' ? 'bg-[#0F172A] text-white' : 'text-(--ros-text-secondary)'"
                        @click="billingCycle = 'monthly'"
                    >
                        {{ t('home.billing_monthly') }}
                    </button>
                    <button
                        type="button"
                        class="rounded-full px-5 py-2 text-xs font-semibold transition"
                        :class="billingCycle === 'yearly' ? 'bg-[#0F172A] text-white' : 'text-(--ros-text-secondary)'"
                        @click="billingCycle = 'yearly'"
                    >
                        {{ t('home.billing_yearly') }}
                    </button>
                </div>
            </div>

            <div class="mt-8 grid w-full gap-6 sm:grid-cols-2 lg:grid-cols-4">
                <article
                    v-for="plan in plans"
                    :key="plan.id"
                    class="flex flex-col justify-between rounded-2xl border bg-white p-6"
                    :class="plan.is_featured ? 'border-(--ros-primary) ring-2 ring-blue-500/20' : 'border-(--ros-border)'"
                >
                    <div>
                        <div class="flex items-center justify-between gap-2">
                            <h2 class="text-lg font-bold text-(--ros-text-primary)">{{ pickLocalized(plan.name) }}</h2>
                            <span
                                v-if="plan.is_featured"
                                class="inline-flex items-center gap-1 rounded-full bg-blue-50 px-2 py-0.5 text-[11px] font-semibold text-(--ros-primary)"
                            >
                                <Sparkles class="h-3 w-3" />
                                Pro
                            </span>
                        </div>
                        <p class="mt-2 text-xs text-(--ros-text-secondary)">{{ pickLocalized(plan.description) }}</p>
                        <div class="mt-4 flex items-baseline gap-1">
                            <span class="text-2xl font-bold text-(--ros-text-primary)">
                                {{ billingCycle === 'yearly' ? plan.price_yearly_formatted : plan.price_monthly_formatted }}
                            </span>
                            <span class="text-xs text-(--ros-text-secondary)">
                                {{ billingCycle === 'yearly' ? t('home.per_year') : t('home.per_month') }}
                            </span>
                        </div>
                        <ul class="mt-5 space-y-2 border-t border-(--ros-border) pt-4 text-xs text-(--ros-text-secondary)">
                            <li class="flex items-center gap-2"><Check class="h-3.5 w-3.5 text-(--ros-success)" />{{ t('home.quotas.menus', { count: plan.quotas.max_menus }) }}</li>
                            <li class="flex items-center gap-2"><Check class="h-3.5 w-3.5 text-(--ros-success)" />{{ t('home.quotas.products', { count: plan.quotas.max_products }) }}</li>
                            <li class="flex items-center gap-2"><Check class="h-3.5 w-3.5 text-(--ros-success)" />{{ t('home.quotas.staff', { count: plan.quotas.max_staff }) }}</li>
                            <li class="flex items-center gap-2"><Check class="h-3.5 w-3.5 text-(--ros-success)" />{{ t('home.quotas.tables', { count: plan.quotas.max_tables }) }}</li>
                        </ul>
                    </div>
                    <RouterLink
                        :to="{ path: '/register', query: { plan: plan.code, cycle: billingCycle } }"
                        class="mt-6 block rounded-xl bg-(--ros-primary) px-4 py-2.5 text-center text-xs font-semibold text-white transition hover:bg-(--ros-primary-hover)"
                    >
                        {{ t('home.cta_register') }}
                    </RouterLink>
                </article>
            </div>
        </section>

        <DeveloperProfileCard />
    </PublicLayout>
</template>
