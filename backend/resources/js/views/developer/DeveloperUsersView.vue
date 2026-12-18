<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import DeveloperLayout from '@/components/DeveloperLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const loading = ref(true);
const users = ref<any[]>([]);
const scopeFilter = ref('');

async function load(): Promise<void> {
    loading.value = true;
    try {
        const { data } = await api.get('/developer/users', {
            params: { account_scope: scopeFilter.value || undefined },
        });
        users.value = data.data;
    } finally {
        loading.value = false;
    }
}

async function toggleStatus(user: any): Promise<void> {
    const next = user.status === 'active' ? 'suspended' : 'active';
    await api.patch(`/developer/users/${user.id}/status`, { status: next });
    await load();
}

onMounted(load);
</script>

<template>
    <DeveloperLayout>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="text-2xl font-bold text-(--ros-text-primary)">{{ t('dev.nav.users') }}</h2>
            <select v-model="scopeFilter" class="rounded-xl border border-(--ros-border) bg-white px-3 py-2 text-xs" @change="load">
                <option value="">{{ t('dev.users_view.all_scopes') }}</option>
                <option value="platform_developer">{{ t('dev.users_view.platform_devs') }}</option>
                <option value="tenant_member">{{ t('dev.users_view.restaurant_members') }}</option>
            </select>
        </div>

        <div class="mt-6">
            <SkeletonLoader v-if="loading" variant="table" :count="5" />
            <div v-else class="ros-glass overflow-x-auto rounded-3xl">
                <table class="min-w-full divide-y divide-(--ros-border) text-xs">
                    <thead class="bg-white/60 text-(--ros-text-secondary)">
                        <tr>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.users_view.col_user') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.users_view.col_scope') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.users_view.col_mfa') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.users_view.col_status') }}</th>
                            <th class="px-4 py-3 text-end font-semibold">{{ t('dev.users_view.col_action') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-(--ros-border)">
                        <tr v-for="u in users" :key="u.id">
                            <td class="px-4 py-3">
                                <p class="font-semibold">{{ u.name }}</p>
                                <p class="text-(--ros-text-secondary)">{{ u.email }}</p>
                            </td>
                            <td class="px-4 py-3 font-mono">{{ u.account_scope }}</td>
                            <td class="px-4 py-3">{{ u.mfa_enabled ? t('common.enabled') : t('common.off') }}</td>
                            <td class="px-4 py-3 font-mono">{{ u.status }}</td>
                            <td class="px-4 py-3 text-end">
                                <button
                                    type="button"
                                    class="rounded-xl border border-(--ros-border) bg-white px-3 py-1.5 font-semibold hover:bg-slate-50"
                                    @click="toggleStatus(u)"
                                >
                                    {{ u.status === 'active' ? t('dev.actions.suspend') : t('dev.actions.reactivate') }}
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </DeveloperLayout>
</template>
