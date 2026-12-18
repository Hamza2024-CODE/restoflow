<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import DeveloperLayout from '@/components/DeveloperLayout.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const tab = ref<'audit' | 'security' | 'logins'>('audit');
const auditLogs = ref<any[]>([]);
const securityEvents = ref<any[]>([]);
const loginAttempts = ref<any[]>([]);

async function load(): Promise<void> {
    const [a, s, l] = await Promise.all([
        api.get('/developer/audit-logs'),
        api.get('/developer/security-events'),
        api.get('/developer/login-attempts'),
    ]);
    auditLogs.value = a.data.data;
    securityEvents.value = s.data.data;
    loginAttempts.value = l.data.data;
}

onMounted(load);
</script>

<template>
    <DeveloperLayout>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="text-xl font-bold text-(--ros-text-primary)">{{ t('dev.nav.audit') }}</h2>
            <div class="inline-flex rounded-xl border border-(--ros-border) bg-white p-1 text-xs font-semibold">
                <button type="button" class="rounded-lg px-3 py-1.5" :class="tab === 'audit' ? 'bg-(--ros-primary) text-white' : 'text-(--ros-text-secondary)'" @click="tab = 'audit'">Audit Logs</button>
                <button type="button" class="rounded-lg px-3 py-1.5" :class="tab === 'security' ? 'bg-(--ros-primary) text-white' : 'text-(--ros-text-secondary)'" @click="tab = 'security'">Security Events</button>
                <button type="button" class="rounded-lg px-3 py-1.5" :class="tab === 'logins' ? 'bg-(--ros-primary) text-white' : 'text-(--ros-text-secondary)'" @click="tab = 'logins'">Login Attempts</button>
            </div>
        </div>

        <div class="mt-6 overflow-x-auto rounded-2xl border border-(--ros-border) bg-white">
            <table v-if="tab === 'audit'" class="min-w-full divide-y divide-(--ros-border) text-xs">
                <thead class="bg-(--ros-bg-light) text-(--ros-text-secondary)">
                    <tr>
                        <th class="px-4 py-3 text-start font-semibold">Action</th>
                        <th class="px-4 py-3 text-start font-semibold">Actor</th>
                        <th class="px-4 py-3 text-start font-semibold">Restaurant</th>
                        <th class="px-4 py-3 text-start font-semibold">IP</th>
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
                <thead class="bg-(--ros-bg-light) text-(--ros-text-secondary)">
                    <tr>
                        <th class="px-4 py-3 text-start font-semibold">Event</th>
                        <th class="px-4 py-3 text-start font-semibold">Severity</th>
                        <th class="px-4 py-3 text-start font-semibold">Path</th>
                        <th class="px-4 py-3 text-start font-semibold">IP</th>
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
                <thead class="bg-(--ros-bg-light) text-(--ros-text-secondary)">
                    <tr>
                        <th class="px-4 py-3 text-start font-semibold">Email</th>
                        <th class="px-4 py-3 text-start font-semibold">Context</th>
                        <th class="px-4 py-3 text-start font-semibold">Result</th>
                        <th class="px-4 py-3 text-start font-semibold">Reason</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-(--ros-border)">
                    <tr v-for="la in loginAttempts" :key="la.id">
                        <td class="px-4 py-3">{{ la.email }}</td>
                        <td class="px-4 py-3 font-mono">{{ la.login_context }}</td>
                        <td class="px-4 py-3 font-mono">{{ la.successful ? 'success' : 'failed' }}</td>
                        <td class="px-4 py-3 font-mono text-(--ros-text-secondary)">{{ la.failure_reason || '-' }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </DeveloperLayout>
</template>
