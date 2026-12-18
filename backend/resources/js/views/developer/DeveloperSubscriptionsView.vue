<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import DeveloperLayout from '@/components/DeveloperLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const loading = ref(true);
const subscriptions = ref<any[]>([]);
const plans = ref<any[]>([]);
const restaurants = ref<any[]>([]);
const message = ref<string | null>(null);

const assignForm = reactive({
    restaurant_id: '',
    plan_id: '',
    billing_cycle: 'monthly',
    notes: '',
});

async function load(): Promise<void> {
    loading.value = true;
    try {
        const [subRes, planRes, restRes] = await Promise.all([
            api.get('/developer/subscriptions'),
            api.get('/developer/plans'),
            api.get('/developer/restaurants'),
        ]);
        subscriptions.value = subRes.data.data;
        plans.value = planRes.data.data;
        restaurants.value = restRes.data.data;
    } finally {
        loading.value = false;
    }
}

async function assign(): Promise<void> {
    await api.post('/developer/subscriptions', assignForm);
    message.value = t('dev.subscriptions_view.assigned_msg');
    await load();
}

async function savePlan(plan: any): Promise<void> {
    await api.patch(`/developer/plans/${plan.id}`, {
        price_monthly_minor: Number(plan.price_monthly_minor),
        price_yearly_minor: Number(plan.price_yearly_minor),
        max_products: Number(plan.max_products),
        max_tables: Number(plan.max_tables),
    });
    message.value = t('dev.subscriptions_view.plan_updated_msg', { code: plan.code });
    await load();
}

onMounted(load);
</script>

<template>
    <DeveloperLayout>
        <h2 class="text-2xl font-bold text-(--ros-text-primary)">{{ t('dev.nav.subscriptions') }}</h2>
        <div v-if="message" class="mt-4 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs font-medium text-emerald-800">{{ message }}</div>

        <form class="ros-glass mt-6 grid gap-3 rounded-3xl p-5 sm:grid-cols-4" @submit.prevent="assign">
            <select v-model="assignForm.restaurant_id" required class="rounded-xl border border-(--ros-border) bg-white px-3 py-2 text-xs">
                <option value="">{{ t('dev.subscriptions_view.select_restaurant') }}</option>
                <option v-for="r in restaurants" :key="r.id" :value="r.id">{{ r.name }}</option>
            </select>
            <select v-model="assignForm.plan_id" required class="rounded-xl border border-(--ros-border) bg-white px-3 py-2 text-xs">
                <option value="">{{ t('dev.subscriptions_view.select_plan') }}</option>
                <option v-for="p in plans" :key="p.id" :value="p.id">{{ p.code }}</option>
            </select>
            <select v-model="assignForm.billing_cycle" class="rounded-xl border border-(--ros-border) bg-white px-3 py-2 text-xs">
                <option value="trial">{{ t('dev.subscriptions_view.cycle_trial') }}</option>
                <option value="monthly">{{ t('dev.subscriptions_view.cycle_monthly') }}</option>
                <option value="yearly">{{ t('dev.subscriptions_view.cycle_yearly') }}</option>
            </select>
            <button type="submit" class="rounded-xl bg-(--ros-primary) px-4 py-2 text-xs font-semibold text-white">
                {{ t('dev.subscriptions_view.assign_plan') }}
            </button>
        </form>

        <div class="mt-6">
            <SkeletonLoader v-if="loading" variant="table" :count="5" />
            <div v-else class="ros-glass overflow-x-auto rounded-3xl">
                <table class="min-w-full divide-y divide-(--ros-border) text-xs">
                    <thead class="bg-white/60 text-(--ros-text-secondary)">
                        <tr>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.subscriptions_view.col_restaurant') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.subscriptions_view.col_plan') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.subscriptions_view.col_cycle') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.subscriptions_view.col_status') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.subscriptions_view.col_ends_at') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-(--ros-border)">
                        <tr v-for="s in subscriptions" :key="s.id">
                            <td class="px-4 py-3 font-semibold">{{ s.restaurant?.name }}</td>
                            <td class="px-4 py-3 font-mono">{{ s.plan?.code }}</td>
                            <td class="px-4 py-3 font-mono">{{ s.billing_cycle }}</td>
                            <td class="px-4 py-3 font-mono">{{ s.status }}</td>
                            <td class="px-4 py-3 font-mono text-(--ros-text-secondary)">{{ s.ends_at || '-' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <h3 class="mt-8 text-base font-bold text-(--ros-text-primary)">{{ t('dev.subscriptions_view.quotas_heading') }}</h3>
        <div class="mt-4 grid gap-4 md:grid-cols-2">
            <div v-for="plan in plans" :key="plan.id" class="ros-glass rounded-3xl p-5 text-xs">
                <p class="font-mono text-sm font-bold text-(--ros-primary)">{{ plan.code }}</p>
                <div class="mt-3 grid grid-cols-2 gap-3">
                    <label class="block">
                        <span class="text-(--ros-text-secondary)">{{ t('dev.subscriptions_view.monthly_minor') }}</span>
                        <input v-model="plan.price_monthly_minor" type="number" class="mt-1 w-full rounded-xl border border-(--ros-border) bg-white px-2.5 py-1.5" />
                    </label>
                    <label class="block">
                        <span class="text-(--ros-text-secondary)">{{ t('dev.subscriptions_view.max_products') }}</span>
                        <input v-model="plan.max_products" type="number" class="mt-1 w-full rounded-xl border border-(--ros-border) bg-white px-2.5 py-1.5" />
                    </label>
                </div>
                <button type="button" class="mt-3 rounded-xl bg-(--ros-bg-dark) px-3.5 py-2 font-semibold text-white" @click="savePlan(plan)">
                    {{ t('dev.actions.save') }}
                </button>
            </div>
        </div>
    </DeveloperLayout>
</template>
