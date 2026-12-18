<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Trash2 } from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const discounts = ref<any[]>([]);
const loading = ref(true);
const confirmTarget = ref<any | null>(null);
const form = reactive({
    code: '',
    name_en: '',
    discount_type: 'percentage_bps',
    value: 1000,
    min_order_minor: 0,
});

async function load(): Promise<void> {
    loading.value = true;
    try {
        const { data } = await api.get('/restaurant/discounts');
        discounts.value = data.data;
    } finally {
        loading.value = false;
    }
}

async function create(): Promise<void> {
    await api.post('/restaurant/discounts', {
        code: form.code || null,
        name: { en: form.name_en },
        discount_type: form.discount_type,
        value: Number(form.value),
        min_order_minor: Number(form.min_order_minor),
    });
    form.code = '';
    form.name_en = '';
    await load();
}

async function toggle(d: any): Promise<void> {
    await api.patch(`/restaurant/discounts/${d.id}`, { is_active: !d.is_active });
    await load();
}

async function remove(): Promise<void> {
    if (!confirmTarget.value) return;
    await api.delete(`/restaurant/discounts/${confirmTarget.value.id}`);
    confirmTarget.value = null;
    await load();
}

onMounted(load);
</script>

<template>
    <RestaurantLayout v-slot="{ darkTheme }">
        <h2 class="text-xl font-bold">{{ t('rest.nav.discounts') }}</h2>

        <form class="mt-6 grid gap-3 rounded-2xl border p-5 sm:grid-cols-5" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'" @submit.prevent="create">
            <input v-model="form.code" type="text" placeholder="COUPON (optional)" class="rounded-xl border border-(--ros-border) px-3 py-2 text-xs uppercase" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
            <input v-model="form.name_en" type="text" required placeholder="Offer Name" class="rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
            <select v-model="form.discount_type" class="rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'">
                <option value="percentage_bps">Percentage (bps, 1000=10%)</option>
                <option value="fixed_minor">Fixed (minor units)</option>
            </select>
            <input v-model="form.value" type="number" required min="1" class="rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
            <button type="submit" class="rounded-xl bg-(--ros-primary) px-4 py-2 text-xs font-semibold text-white">Create</button>
        </form>

        <div class="mt-6 overflow-x-auto rounded-2xl border" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
            <SkeletonLoader v-if="loading" variant="table" :count="5" :dark="darkTheme" />
            <div v-else-if="discounts.length === 0" class="p-8 text-center text-xs text-(--ros-text-secondary)">{{ t('rest.empty_state') }}</div>
            <table v-else class="min-w-full divide-y divide-(--ros-border) text-xs">
                <thead>
                    <tr>
                        <th class="px-4 py-3 text-start font-semibold">Code / Name</th>
                        <th class="px-4 py-3 text-start font-semibold">Type</th>
                        <th class="px-4 py-3 text-start font-semibold">Value</th>
                        <th class="px-4 py-3 text-end font-semibold">Actions</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-(--ros-border)">
                    <tr v-for="d in discounts" :key="d.id">
                        <td class="px-4 py-3">
                            <span class="font-mono font-bold">{{ d.code || 'AUTO' }}</span> — {{ d.name?.en }}
                        </td>
                        <td class="px-4 py-3 font-mono">{{ d.discount_type }}</td>
                        <td class="px-4 py-3 font-mono">{{ d.value }}</td>
                        <td class="px-4 py-3 text-end">
                            <div class="inline-flex items-center gap-2">
                                <button type="button" class="rounded-full px-2.5 py-0.5 font-mono text-[11px] font-semibold" :class="d.is_active ? 'bg-emerald-50 text-(--ros-success)' : 'bg-slate-100 text-(--ros-text-secondary)'" @click="toggle(d)">
                                    {{ d.is_active ? 'active' : 'paused' }}
                                </button>
                                <button type="button" aria-label="Delete discount" class="text-(--ros-danger)" @click="confirmTarget = d"><Trash2 class="h-4 w-4" /></button>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="confirmTarget" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
            <div class="w-full max-w-sm rounded-2xl border border-(--ros-border) bg-white p-6 text-xs text-(--ros-text-primary)">
                <h3 class="text-sm font-bold">{{ t('rest.confirm_delete') }}</h3>
                <p class="mt-2 text-(--ros-text-secondary)">Delete discount {{ confirmTarget.code || confirmTarget.name?.en }}?</p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="rounded-xl border border-(--ros-border) px-4 py-2 font-semibold" @click="confirmTarget = null">Cancel</button>
                    <button type="button" class="rounded-xl bg-(--ros-danger) px-4 py-2 font-semibold text-white" @click="remove">Delete</button>
                </div>
            </div>
        </div>
    </RestaurantLayout>
</template>
