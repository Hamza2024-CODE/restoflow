<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { FileText, RefreshCw, Search } from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const logs = ref<any[]>([]);
const loading = ref(true);
const actionFilter = ref('');
const page = ref(1);
const lastPage = ref(1);

async function load(targetPage = 1): Promise<void> {
    loading.value = true;
    page.value = targetPage;
    try {
        const { data } = await api.get('/restaurant/audit-logs', {
            params: {
                page: page.value,
                action: actionFilter.value || undefined,
            },
        });
        logs.value = data.data;
        lastPage.value = data.last_page || 1;
    } finally {
        loading.value = false;
    }
}

onMounted(() => load(1));
</script>

<template>
    <RestaurantLayout v-slot="{ darkTheme }">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-2.5">
                <FileText class="h-5 w-5 text-(--ros-primary)" />
                <h2 class="text-xl font-bold">{{ t('rest.nav.audit') }}</h2>
            </div>

            <div class="flex items-center gap-2">
                <div class="relative">
                    <Search class="pointer-events-none absolute top-2.5 start-3 h-4 w-4 text-(--ros-text-secondary)" />
                    <input
                        v-model="actionFilter"
                        type="text"
                        :placeholder="t('rest.audit.filter_placeholder')"
                        class="rounded-xl border py-2 ps-9 pe-3 text-xs focus:border-(--ros-primary) focus:outline-none"
                        :class="darkTheme ? 'border-slate-700 bg-slate-900 text-slate-100' : 'border-(--ros-border) bg-white text-(--ros-text-primary)'"
                        @keyup.enter="load(1)"
                    />
                </div>
                <button
                    type="button"
                    :aria-label="t('rest.audit.refresh_aria')"
                    class="inline-flex items-center gap-1.5 rounded-xl border border-(--ros-border) px-3 py-2 text-xs font-semibold"
                    @click="load(page)"
                >
                    <RefreshCw class="h-3.5 w-3.5" :class="loading ? 'animate-spin' : ''" />
                    <span>{{ t('dev.actions.refresh') }}</span>
                </button>
            </div>
        </div>

        <div class="mt-6 overflow-x-auto rounded-3xl" :class="darkTheme ? 'border border-slate-800 bg-slate-900/90' : 'ros-glass'">
            <SkeletonLoader v-if="loading" variant="table" :count="6" :dark="darkTheme" />
            <div v-else-if="logs.length === 0" class="p-8 text-center text-xs text-(--ros-text-secondary)">{{ t('rest.empty_state') }}</div>
            <table v-else class="min-w-full divide-y divide-(--ros-border) text-xs">
                <thead>
                    <tr>
                        <th class="px-4 py-3 text-start font-semibold">{{ t('rest.audit.action_col') }}</th>
                        <th class="px-4 py-3 text-start font-semibold">{{ t('rest.audit.actor_col') }}</th>
                        <th class="px-4 py-3 text-start font-semibold">{{ t('rest.audit.ip_col') }}</th>
                        <th class="px-4 py-3 text-end font-semibold">{{ t('rest.audit.timestamp_col') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-(--ros-border)">
                    <tr v-for="log in logs" :key="log.id">
                        <td class="px-4 py-3 font-mono font-semibold text-(--ros-primary)">{{ log.action }}</td>
                        <td class="px-4 py-3">{{ log.actor?.email || log.actor_type }}</td>
                        <td class="px-4 py-3 font-mono">{{ log.ip_address || '-' }}</td>
                        <td class="px-4 py-3 text-end font-mono text-(--ros-text-secondary)">{{ log.created_at }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div v-if="lastPage > 1" class="mt-4 flex items-center justify-end gap-2 text-xs">
            <button type="button" :disabled="page <= 1" class="rounded-lg border border-(--ros-border) px-3 py-1 disabled:opacity-50" @click="load(page - 1)">{{ t('common.prev') }}</button>
            <span class="font-mono tabular-nums">{{ page }} / {{ lastPage }}</span>
            <button type="button" :disabled="page >= lastPage" class="rounded-lg border border-(--ros-border) px-3 py-1 disabled:opacity-50" @click="load(page + 1)">{{ t('common.next') }}</button>
        </div>
    </RestaurantLayout>
</template>
