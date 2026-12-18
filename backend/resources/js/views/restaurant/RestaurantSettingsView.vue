<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const loading = ref(true);
const feedback = ref<string | null>(null);
const error = ref<string | null>(null);

const form = reactive({
    tax_rate_bps: 1900,
    tax_inclusive: true,
    service_charge_bps: 0,
    order_prefix: 'ORD',
    auto_accept_orders: false,
    allow_dine_in: true,
    allow_takeaway: true,
    allow_pickup: true,
    require_customer_phone: true,
    kds_sound_enabled: true,
    kds_auto_refresh_seconds: 5,
    printer_paper_width_mm: 80,
    cash_payment_enabled: true,
    online_payment_enabled: false,
});

async function load(): Promise<void> {
    loading.value = true;
    try {
        const { data } = await api.get('/restaurant/settings');
        Object.assign(form, data.data);
    } finally {
        loading.value = false;
    }
}

async function save(): Promise<void> {
    feedback.value = null;
    error.value = null;
    try {
        await api.patch('/restaurant/settings', form);
        feedback.value = t('rest.settings.saved_msg');
    } catch (err: any) {
        error.value = err?.response?.data?.message || t('rest.settings.save_error');
    }
}

onMounted(load);
</script>

<template>
    <RestaurantLayout v-slot="{ darkTheme }">
        <h2 class="text-xl font-bold">{{ t('rest.nav.settings') }}</h2>
        <div v-if="feedback" class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2 text-xs text-emerald-800">{{ feedback }}</div>
        <div v-if="error" class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-2 text-xs text-red-800">{{ error }}</div>

        <SkeletonLoader v-if="loading" variant="detail" class="mt-6" :dark="darkTheme" />

        <form v-else class="mt-6 grid gap-4 rounded-3xl p-6 text-xs sm:grid-cols-2" :class="darkTheme ? 'border border-slate-800 bg-slate-900/90' : 'ros-glass'" @submit.prevent="save">
            <div>
                <label class="block font-semibold">{{ t('rest.settings.tax_rate_bps') }}</label>
                <input v-model="form.tax_rate_bps" type="number" min="0" max="5000" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
            </div>
            <div>
                <label class="block font-semibold">{{ t('rest.settings.order_prefix') }}</label>
                <input v-model="form.order_prefix" type="text" maxlength="12" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 uppercase" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
            </div>
            <div>
                <label class="block font-semibold">{{ t('rest.settings.paper_width') }}</label>
                <select v-model="form.printer_paper_width_mm" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'">
                    <option :value="80">80 mm</option>
                    <option :value="58">58 mm</option>
                </select>
            </div>
            <div>
                <label class="block font-semibold">{{ t('rest.settings.kds_refresh_sec') }}</label>
                <input v-model="form.kds_auto_refresh_seconds" type="number" min="2" max="60" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
            </div>
            <label class="flex items-center gap-2"><input v-model="form.allow_dine_in" type="checkbox" /> {{ t('rest.settings.allow_dine_in') }}</label>
            <label class="flex items-center gap-2"><input v-model="form.allow_takeaway" type="checkbox" /> {{ t('rest.settings.allow_takeaway') }}</label>
            <label class="flex items-center gap-2"><input v-model="form.allow_pickup" type="checkbox" /> {{ t('rest.settings.allow_pickup') }}</label>
            <label class="flex items-center gap-2"><input v-model="form.kds_sound_enabled" type="checkbox" /> {{ t('rest.settings.kds_sound') }}</label>
            <label class="flex items-center gap-2"><input v-model="form.cash_payment_enabled" type="checkbox" /> {{ t('rest.settings.cash_enabled') }}</label>
            <label class="flex items-center gap-2"><input v-model="form.tax_inclusive" type="checkbox" /> {{ t('rest.settings.tax_inclusive') }}</label>

            <div class="sm:col-span-2">
                <button type="submit" class="rounded-xl bg-(--ros-primary) px-5 py-2.5 font-semibold text-white shadow-sm hover:opacity-90">
                    {{ t('dev.actions.save') }}
                </button>
            </div>
        </form>
    </RestaurantLayout>
</template>
