<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import DeveloperLayout from '@/components/DeveloperLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const loading = ref(true);
const tab = ref<'audit' | 'security' | 'logins'>('audit');
const auditLogs = ref<any[]>([]);
const securityEvents = ref<any[]>([]);
const loginAttempts = ref<any[]>([]);

async function load(): Promise<void> {
    loading.value = true;
    try {
        const [a, s, l] = await Promise.all([
            api.get('/developer/audit-logs'),
            api.get('/developer/security-events'),
            api.get('/developer/login-attempts'),
        ]);
        auditLogs.value = a.data.data;
        securityEvents.value = s.data.data;
        loginAttempts.value = l.data.data;
    } finally {
        loading.value = false;
    }
}

onMounted(load);
</script>

<template>
    <DeveloperLayout>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="text-2xl font-bold text-(--ros-text-primary)">{{ t('dev.nav.audit') }}</h2>
            <div class="ros-glass-pill inline-flex rounded-full p-1 text-xs font-semibold">
                <button type="button" class="rounded-full px-3.5 py-1.5 transition" :class="tab === 'audit' ? 'bg-(--ros-primary) text-white' : 'text-(--ros-text-secondary)'" @click="tab = 'audit'">
                    {{ t('dev.audit_view.tab_audit') }}
                </button>
                <button type="button" class="rounded-full px-3.5 py-1.5 transition" :class="tab === 'security' ? 'bg-(--ros-primary) text-white' : 'text-(--ros-text-secondary)'" @click="tab = 'security'">
                    {{ t('dev.audit_view.tab_security') }}
                </button>
                <button type="button" class="rounded-full px-3.5 py-1.5 transition" :class="tab === 'logins' ? 'bg-(--ros-primary) text-white' : 'text-(--ros-text-secondary)'" @click="tab = 'logins'">
                    {{ t('dev.audit_view.tab_logins') }}
                </button>
            </div>
        </div>

        <div class="mt-6">
            <SkeletonLoader v-if="loading" variant="table" :count="6" />
            <div v-else class="ros-glass overflow-x-auto rounded-3xl">
                <table v-if="tab === 'audit'" class="min-w-full divide-y divide-(--ros-border) text-xs">
                    <thead class="bg-white/60 text-(--ros-text-secondary)">
                        <tr>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.audit_view.col_action') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.audit_view.col_actor') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.audit_view.col_restaurant') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.audit_view.col_ip') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-(--ros-border)">
                        <tr v-for="item in auditLogs" :key="item.id">
                            <td class="px-4 py-3 font-mono font-semibold">{{ item.action }}</td>
                            <td class="px-4 py-3">{{ item.actor?.email || item.actor_type }}</td>
                            <td class="px-4 py-3">{{ item.restaurant?.name || '-' }}</td>
                            <td class="px-4 py-3 font-mono">{{ item.ip_address }}</td>
                        </tr>
                    </tbody>
                </table>

                <table v-else-if="tab === 'security'" class="min-w-full divide-y divide-(--ros-border) text-xs">
                    <thead class="bg-white/60 text-(--ros-text-secondary)">
                        <tr>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.audit_view.col_event') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.audit_view.col_severity') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.audit_view.col_path') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.audit_view.col_ip') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-(--ros-border)">
                        <tr v-for="ev in securityEvents" :key="ev.id">
                            <td class="px-4 py-3 font-mono font-semibold">{{ ev.event_type }}</td>
                            <td class="px-4 py-3 font-mono text-(--ros-danger)">{{ ev.severity }}</td>
                            <td class="px-4 py-3 font-mono">{{ ev.path }}</td>
                            <td class="px-4 py-3 font-mono">{{ ev.ip_address }}</td>
                        </tr>
                    </tbody>
                </table>

                <table v-else class="min-w-full divide-y divide-(--ros-border) text-xs">
                    <thead class="bg-white/60 text-(--ros-text-secondary)">
                        <tr>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.audit_view.col_email') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.audit_view.col_context') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.audit_view.col_result') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('dev.audit_view.col_reason') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-(--ros-border)">
                        <tr v-for="la in loginAttempts" :key="la.id">
                            <td class="px-4 py-3">{{ la.email }}</td>
                            <td class="px-4 py-3 font-mono">{{ la.login_context }}</td>
                            <td class="px-4 py-3">{{ la.successful ? t('common.success') : t('common.failed') }}</td>
                            <td class="px-4 py-3 font-mono text-(--ros-text-secondary)">{{ la.failure_reason || '-' }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </DeveloperLayout>
</template>
