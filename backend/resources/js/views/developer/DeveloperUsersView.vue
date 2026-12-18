<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import DeveloperLayout from '@/components/DeveloperLayout.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const users = ref<any[]>([]);
const scopeFilter = ref('');

async function load(): Promise<void> {
    const { data } = await api.get('/developer/users', {
        params: { account_scope: scopeFilter.value || undefined },
    });
    users.value = data.data;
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
            <h2 class="text-xl font-bold text-(--ros-text-primary)">{{ t('dev.nav.users') }}</h2>
            <select v-model="scopeFilter" class="rounded-xl border border-(--ros-border) bg-white px-3 py-2 text-xs" @change="load">
                <option value="">All Scopes</option>
                <option value="platform_developer">Platform Developers</option>
                <option value="tenant_member">Restaurant Members</option>
            </select>
        </div>

        <div class="mt-6 overflow-x-auto rounded-2xl border border-(--ros-border) bg-white">
            <table class="min-w-full divide-y divide-(--ros-border) text-xs">
                <thead class="bg-(--ros-bg-light) text-(--ros-text-secondary)">
                    <tr>
                        <th class="px-4 py-3 text-start font-semibold">User</th>
                        <th class="px-4 py-3 text-start font-semibold">Scope</th>
                        <th class="px-4 py-3 text-start font-semibold">MFA</th>
                        <th class="px-4 py-3 text-start font-semibold">Status</th>
                        <th class="px-4 py-3 text-end font-semibold">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-(--ros-border)">
                    <tr v-for="u in users" :key="u.id">
                        <td class="px-4 py-3">
                            <p class="font-semibold">{{ u.name }}</p>
                            <p class="text-(--ros-text-secondary)">{{ u.email }}</p>
                        </td>
                        <td class="px-4 py-3 font-mono">{{ u.account_scope }}</td>
                        <td class="px-4 py-3 font-mono">{{ u.mfa_enabled ? 'enabled' : 'off' }}</td>
                        <td class="px-4 py-3 font-mono">{{ u.status }}</td>
                        <td class="px-4 py-3 text-end">
                            <button
                                type="button"
                                class="rounded-lg border border-(--ros-border) px-2.5 py-1 font-semibold hover:bg-slate-50"
                                @click="toggleStatus(u)"
                            >
                                {{ u.status === 'active' ? t('dev.actions.suspend') : t('dev.actions.reactivate') }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </DeveloperLayout>
</template>
