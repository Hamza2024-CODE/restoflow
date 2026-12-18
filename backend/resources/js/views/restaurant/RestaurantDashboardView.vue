<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { Layers, Percent, ShoppingBag, Users, Utensils } from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const data = ref<Record<string, any> | null>(null);

onMounted(async () => {
    const res = await api.get('/restaurant/dashboard');
    data.value = res.data;
});
</script>

<template>
    <RestaurantLayout v-slot="{ darkTheme }">
        <h2 class="text-xl font-bold">{{ t('rest.nav.dashboard') }}</h2>

        <div v-if="data" class="mt-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="rounded-2xl border p-5" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                <div class="flex items-center justify-between text-xs text-(--ros-text-secondary)">
                    <span>Products</span>
                    <Utensils class="h-4 w-4 text-(--ros-primary)" />
                </div>
                <p class="mt-2 text-2xl font-bold">{{ data.kpis.products }} <span class="text-xs font-normal text-(--ros-text-secondary)">/ {{ data.quotas.limits.max_products }}</span></p>
                <p class="mt-1 text-[11px] text-(--ros-success)">{{ data.kpis.available_products }} available</p>
            </div>

            <div class="rounded-2xl border p-5" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                <div class="flex items-center justify-between text-xs text-(--ros-text-secondary)">
                    <span>Categories</span>
                    <Layers class="h-4 w-4 text-(--ros-info)" />
                </div>
                <p class="mt-2 text-2xl font-bold">{{ data.kpis.categories }}</p>
                <p class="mt-1 text-[11px] text-(--ros-text-secondary)">Menus: {{ data.kpis.menus }} / {{ data.quotas.limits.max_menus }}</p>
            </div>

            <div class="rounded-2xl border p-5" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                <div class="flex items-center justify-between text-xs text-(--ros-text-secondary)">
                    <span>Staff Members</span>
                    <Users class="h-4 w-4 text-(--ros-warning)" />
                </div>
                <p class="mt-2 text-2xl font-bold">{{ data.kpis.staff }} <span class="text-xs font-normal text-(--ros-text-secondary)">/ {{ data.quotas.limits.max_staff }}</span></p>
                <p class="mt-1 text-[11px] text-(--ros-text-secondary)">Active discounts: {{ data.kpis.active_discounts }}</p>
            </div>

            <div class="rounded-2xl border p-5" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                <div class="flex items-center justify-between text-xs text-(--ros-text-secondary)">
                    <span>Today Orders</span>
                    <ShoppingBag class="h-4 w-4 text-(--ros-success)" />
                </div>
                <p class="mt-2 text-2xl font-bold">{{ data.kpis.orders_today }}</p>
                <p class="mt-1 font-mono text-xs text-(--ros-success)">{{ data.kpis.revenue_today_formatted }}</p>
            </div>
        </div>

        <div v-if="data" class="mt-6 grid gap-6 lg:grid-cols-2">
            <div class="rounded-2xl border p-6" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                <h3 class="text-sm font-bold">Subscription & Quotas</h3>
                <div class="mt-4 space-y-2 text-xs">
                    <div class="flex justify-between">
                        <span class="text-(--ros-text-secondary)">Active Plan</span>
                        <span class="font-mono font-bold text-(--ros-primary)">{{ data.subscription?.plan?.code || 'free_trial' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-(--ros-text-secondary)">Subscription Status</span>
                        <span class="font-mono font-semibold">{{ data.subscription?.status || 'pending' }}</span>
                    </div>
                    <div class="flex justify-between">
                        <span class="text-(--ros-text-secondary)">Tables Used</span>
                        <span class="font-mono">{{ data.kpis.tables }} / {{ data.quotas.limits.max_tables }}</span>
                    </div>
                </div>
                <RouterLink to="/app/billing" class="mt-4 inline-block rounded-xl bg-(--ros-primary) px-4 py-2 text-xs font-semibold text-white">
                    Manage Billing & Support
                </RouterLink>
            </div>

            <div class="rounded-2xl border p-6" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                <h3 class="text-sm font-bold">Quick Shortcuts</h3>
                <div class="mt-4 grid grid-cols-2 gap-3 text-xs font-semibold">
                    <RouterLink to="/app/catalog" class="rounded-xl border border-(--ros-border) p-3 text-center hover:border-(--ros-primary)">Manage Catalog</RouterLink>
                    <RouterLink to="/app/staff" class="rounded-xl border border-(--ros-border) p-3 text-center hover:border-(--ros-primary)">Manage Staff</RouterLink>
                    <RouterLink to="/app/discounts" class="rounded-xl border border-(--ros-border) p-3 text-center hover:border-(--ros-primary)">Coupons & Offers</RouterLink>
                    <RouterLink to="/app/profile" class="rounded-xl border border-(--ros-border) p-3 text-center hover:border-(--ros-primary)">Brand & Hours</RouterLink>
                </div>
            </div>
        </div>
    </RestaurantLayout>
</template>
