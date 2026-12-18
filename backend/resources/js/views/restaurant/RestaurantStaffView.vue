<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Shield, UserPlus } from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const staff = ref<any[]>([]);
const roles = ref<any[]>([]);
const loading = ref(true);
const message = ref<string | null>(null);
const error = ref<string | null>(null);
const confirmTarget = ref<any | null>(null);

const inviteForm = reactive({
    name: '',
    email: '',
    phone: '',
    password: '',
    role_name: 'kitchen_staff',
});

async function load(): Promise<void> {
    loading.value = true;
    try {
        const [staffRes, rolesRes] = await Promise.all([
            api.get('/restaurant/staff'),
            api.get('/restaurant/staff/roles'),
        ]);
        staff.value = staffRes.data.data;
        roles.value = rolesRes.data.data;
    } finally {
        loading.value = false;
    }
}

async function addStaff(): Promise<void> {
    message.value = null;
    error.value = null;
    try {
        await api.post('/restaurant/staff', inviteForm);
        message.value = 'Staff member added.';
        inviteForm.name = '';
        inviteForm.email = '';
        inviteForm.phone = '';
        inviteForm.password = '';
        await load();
    } catch (err: any) {
        error.value = err?.response?.data?.message || 'Could not add staff member.';
    }
}

async function updateRole(member: any, roleName: string): Promise<void> {
    error.value = null;
    try {
        await api.patch(`/restaurant/staff/${member.id}`, { role_name: roleName });
        message.value = `Updated role for ${member.user?.name}.`;
        await load();
    } catch (err: any) {
        error.value = err?.response?.data?.message || 'Unable to change role.';
    }
}

async function toggleStatus(member: any): Promise<void> {
    error.value = null;
    const next = member.status === 'active' ? 'suspended' : 'active';
    try {
        await api.patch(`/restaurant/staff/${member.id}`, { status: next });
        confirmTarget.value = null;
        await load();
    } catch (err: any) {
        error.value = err?.response?.data?.message || 'Unable to update staff status.';
    }
}

onMounted(load);
</script>

<template>
    <RestaurantLayout v-slot="{ darkTheme }">
        <h2 class="text-xl font-bold">{{ t('rest.nav.staff') }}</h2>
        <div v-if="message" class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2 text-xs text-emerald-800">{{ message }}</div>
        <div v-if="error" class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-2 text-xs text-red-800">{{ error }}</div>

        <form class="mt-6 grid gap-3 rounded-2xl border p-5 sm:grid-cols-5" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'" @submit.prevent="addStaff">
            <input v-model="inviteForm.name" type="text" required placeholder="Full Name" class="rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
            <input v-model="inviteForm.email" type="email" required placeholder="Email" class="rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
            <input v-model="inviteForm.password" type="password" required minlength="8" placeholder="Temp Password (8+ chars)" class="rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
            <select v-model="inviteForm.role_name" class="rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'">
                <option v-for="r in roles" :key="r.id" :value="r.name">{{ r.name }}</option>
            </select>
            <button type="submit" class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-(--ros-primary) px-4 py-2 text-xs font-semibold text-white">
                <UserPlus class="h-3.5 w-3.5" />
                <span>Add Staff</span>
            </button>
        </form>

        <div class="mt-6 overflow-x-auto rounded-2xl border" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
            <SkeletonLoader v-if="loading" variant="table" :count="5" :dark="darkTheme" />
            <div v-else-if="staff.length === 0" class="p-8 text-center text-xs text-(--ros-text-secondary)">{{ t('rest.empty_state') }}</div>
            <table v-else class="min-w-full divide-y divide-(--ros-border) text-xs">
                <thead>
                    <tr>
                        <th class="px-4 py-3 text-start font-semibold">Member</th>
                        <th class="px-4 py-3 text-start font-semibold">Role</th>
                        <th class="px-4 py-3 text-start font-semibold">Status</th>
                        <th class="px-4 py-3 text-end font-semibold">Action</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-(--ros-border)">
                    <tr v-for="m in staff" :key="m.id">
                        <td class="px-4 py-3">
                            <p class="font-semibold">{{ m.user?.name }}</p>
                            <p class="text-(--ros-text-secondary)">{{ m.user?.email }}</p>
                        </td>
                        <td class="px-4 py-3">
                            <select
                                :value="m.role?.name"
                                class="rounded-lg border border-(--ros-border) px-2 py-1 font-mono text-[11px]"
                                :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'"
                                @change="updateRole(m, ($event.target as HTMLSelectElement).value)"
                            >
                                <option v-for="r in roles" :key="r.id" :value="r.name">{{ r.name }}</option>
                            </select>
                        </td>
                        <td class="px-4 py-3 font-mono">{{ m.status }}</td>
                        <td class="px-4 py-3 text-end">
                            <button
                                type="button"
                                class="rounded-lg border border-(--ros-border) px-2.5 py-1 font-semibold"
                                @click="m.status === 'active' ? (confirmTarget = m) : toggleStatus(m)"
                            >
                                {{ m.status === 'active' ? 'Suspend' : 'Activate' }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="mt-8 rounded-2xl border p-6 text-xs" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
            <div class="flex items-center gap-2">
                <Shield class="h-4 w-4 text-(--ros-primary)" />
                <h3 class="text-sm font-bold">Role Permissions Matrix</h3>
            </div>
            <div class="mt-4 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
                <div v-for="r in roles" :key="r.id" class="rounded-xl border border-(--ros-border) p-4">
                    <p class="font-mono font-bold text-(--ros-primary)">{{ r.name }}</p>
                    <div class="mt-2 flex flex-wrap gap-1">
                        <span v-for="p in r.permissions" :key="p.id" class="rounded bg-slate-100 px-1.5 py-0.5 font-mono text-[10px] text-(--ros-text-primary)">
                            {{ p.name }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <div v-if="confirmTarget" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4">
            <div class="w-full max-w-sm rounded-2xl border border-(--ros-border) bg-white p-6 text-xs text-(--ros-text-primary)">
                <h3 class="text-sm font-bold">Suspend {{ confirmTarget.user?.name }}?</h3>
                <p class="mt-2 text-(--ros-text-secondary)">Active restaurant API tokens for this staff member will be revoked immediately.</p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="rounded-xl border border-(--ros-border) px-4 py-2 font-semibold" @click="confirmTarget = null">Cancel</button>
                    <button type="button" class="rounded-xl bg-(--ros-danger) px-4 py-2 font-semibold text-white" @click="toggleStatus(confirmTarget)">Confirm Suspend</button>
                </div>
            </div>
        </div>
    </RestaurantLayout>
</template>
