<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { CheckCircle2, PauseCircle, PlayCircle, Search, XCircle } from 'lucide-vue-next';
import DeveloperLayout from '@/components/DeveloperLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const loading = ref(true);
const restaurants = ref<any[]>([]);
const statusFilter = ref('');
const search = ref('');
const reasonModal = ref<{ restaurant: any; action: 'reject' | 'suspend' } | null>(null);
const reasonText = ref('');
const feedback = ref<string | null>(null);

async function load(): Promise<void> {
    loading.value = true;
    try {
        const { data } = await api.get('/developer/restaurants', {
            params: {
                status: statusFilter.value || undefined,
                search: search.value || undefined,
            },
        });
        restaurants.value = data.data;
    } finally {
        loading.value = false;
    }
}

async function approve(id: number): Promise<void> {
    await api.post(`/developer/restaurants/${id}/approve`);
    feedback.value = t('dev.restaurants_view.approved_msg');
    await load();
}

async function reactivate(id: number): Promise<void> {
    await api.post(`/developer/restaurants/${id}/reactivate`);
    feedback.value = t('dev.restaurants_view.reactivated_msg');
    await load();
}

async function confirmReasonAction(): Promise<void> {
    if (!reasonModal.value || reasonText.value.trim().length < 5) return;
    const { restaurant, action } = reasonModal.value;
    await api.post(`/developer/restaurants/${restaurant.id}/${action}`, { reason: reasonText.value.trim() });
    feedback.value = action === 'reject' ? t('dev.restaurants_view.rejected_msg') : t('dev.restaurants_view.suspended_msg');
    reasonModal.value = null;
    reasonText.value = '';
    await load();
}

onMounted(load);
</script>

<template>
    <DeveloperLayout>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="text-2xl font-bold text-(--ros-text-primary)">{{ t('dev.nav.restaurants') }}</h2>
            <div class="flex flex-wrap items-center gap-2">
                <div class="relative">
                    <Search class="pointer-events-none absolute top-2.5 start-3 h-4 w-4 text-(--ros-text-secondary)" />
                    <input
                        v-model="search"
                        type="text"
                        :placeholder="t('dev.restaurants_view.search_placeholder')"
                        class="rounded-xl border border-(--ros-border) bg-white py-2 ps-9 pe-3 text-xs focus:border-(--ros-primary) focus:outline-none"
                        @keyup.enter="load"
                    />
                </div>
                <select v-model="statusFilter" class="rounded-xl border border-(--ros-border) bg-white px-3 py-2 text-xs" @change="load">
                    <option value="">{{ t('dev.restaurants_view.all_statuses') }}</option>
                    <option value="pending_approval">{{ t('dev.restaurants_view.pending_approval') }}</option>
                    <option value="active">{{ t('dev.restaurants_view.active') }}</option>
                    <option value="suspended">{{ t('dev.restaurants_view.suspended') }}</option>
                    <option value="rejected">{{ t('dev.restaurants_view.rejected') }}</option>
                </select>
            </div>
        </div>

        <div v-if="feedback" class="mt-4 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs font-medium text-emerald-800">
            {{ feedback }}
        </div>

        <div class="mt-6">
            <SkeletonLoader v-if="loading" variant="table" :count="5" />
            <div v-else class="ros-glass overflow-x-auto rounded-3xl">
                <table class="min-w-full divide-y divide-(--ros-border) text-start text-xs">
                    <thead class="bg-white/60 text-(--ros-text-secondary)">
                        <tr>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.restaurants_view.col_restaurant') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.restaurants_view.col_contact') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.restaurants_view.col_plan') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.restaurants_view.col_status') }}</th>
                            <th class="px-4 py-3 text-end font-semibold">{{ t('dev.restaurants_view.col_actions') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-(--ros-border)">
                        <tr v-for="r in restaurants" :key="r.id">
                            <td class="px-4 py-3.5">
                                <p class="font-bold text-(--ros-text-primary)">{{ r.name }}</p>
                                <p class="font-mono text-[11px] text-(--ros-text-secondary)">{{ r.slug }} · {{ r.city }}</p>
                            </td>
                            <td class="px-4 py-3.5 text-(--ros-text-secondary)">
                                <p>{{ r.email }}</p>
                                <p>{{ r.phone }}</p>
                            </td>
                            <td class="px-4 py-3.5 font-mono">{{ r.active_subscription?.plan?.code || 'pending' }}</td>
                            <td class="px-4 py-3.5">
                                <span
                                    class="rounded-full px-2.5 py-0.5 font-mono text-[11px] font-semibold"
                                    :class="{
                                        'bg-emerald-50 text-(--ros-success)': r.status === 'active',
                                        'bg-amber-50 text-(--ros-warning)': r.status === 'pending_approval',
                                        'bg-red-50 text-(--ros-danger)': r.status === 'suspended' || r.status === 'rejected',
                                    }"
                                >
                                    {{ r.status }}
                                </span>
                            </td>
                            <td class="px-4 py-3.5">
                                <div class="flex flex-wrap justify-end gap-1.5">
                                    <button
                                        v-if="r.status === 'pending_approval'"
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-xl bg-(--ros-success) px-2.5 py-1.5 font-semibold text-white"
                                        @click="approve(r.id)"
                                    >
                                        <CheckCircle2 class="h-3.5 w-3.5" />
                                        <span>{{ t('dev.actions.approve') }}</span>
                                    </button>
                                    <button
                                        v-if="r.status === 'pending_approval'"
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-xl bg-(--ros-danger) px-2.5 py-1.5 font-semibold text-white"
                                        @click="reasonModal = { restaurant: r, action: 'reject' }"
                                    >
                                        <XCircle class="h-3.5 w-3.5" />
                                        <span>{{ t('dev.actions.reject') }}</span>
                                    </button>
                                    <button
                                        v-if="r.status === 'active'"
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-xl border border-red-200 bg-red-50 px-2.5 py-1.5 font-semibold text-(--ros-danger)"
                                        @click="reasonModal = { restaurant: r, action: 'suspend' }"
                                    >
                                        <PauseCircle class="h-3.5 w-3.5" />
                                        <span>{{ t('dev.actions.suspend') }}</span>
                                    </button>
                                    <button
                                        v-if="r.status === 'suspended'"
                                        type="button"
                                        class="inline-flex items-center gap-1 rounded-xl bg-(--ros-primary) px-2.5 py-1.5 font-semibold text-white"
                                        @click="reactivate(r.id)"
                                    >
                                        <PlayCircle class="h-3.5 w-3.5" />
                                        <span>{{ t('dev.actions.reactivate') }}</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div v-if="reasonModal" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 backdrop-blur-xs p-4">
            <div class="ros-glass w-full max-w-md rounded-3xl p-6">
                <h3 class="text-base font-bold text-(--ros-text-primary)">
                    {{ reasonModal.action === 'reject' ? t('dev.restaurants_view.reject_title') : t('dev.restaurants_view.suspend_title') }}: {{ reasonModal.restaurant.name }}
                </h3>
                <textarea
                    v-model="reasonText"
                    rows="3"
                    :placeholder="t('dev.restaurants_view.reason_placeholder')"
                    class="mt-4 w-full rounded-xl border border-(--ros-border) bg-white p-3 text-xs focus:border-(--ros-primary) focus:outline-none"
                />
                <div class="mt-4 flex justify-end gap-2">
                    <button type="button" class="rounded-xl border border-(--ros-border) bg-white px-4 py-2 text-xs font-semibold" @click="reasonModal = null">
                        {{ t('common.cancel') }}
                    </button>
                    <button type="button" class="rounded-xl bg-(--ros-danger) px-4 py-2 text-xs font-semibold text-white" @click="confirmReasonAction">
                        {{ t('common.confirm') }}
                    </button>
                </div>
            </div>
        </div>
    </DeveloperLayout>
</template>
