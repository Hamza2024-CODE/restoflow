<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { UserPlus } from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const staff = ref<any[]>([]);
const roles = ref<any[]>([]);
const message = ref<string | null>(null);
const error = ref<string | null>(null);

const inviteForm = reactive({
    name: '',
    email: '',
    phone: '',
    password: '',
    role_name: 'kitchen_staff',
});

async function load(): Promise<void> {
    const [staffRes, rolesRes] = await Promise.all([
        api.get('/restaurant/staff'),
        api.get('/restaurant/staff/roles'),
    ]);
    staff.value = staffRes.data.data;
    roles.value = rolesRes.data.data;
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

async function toggleStatus(member: any): Promise<void> {
    const next = member.status === 'active' ? 'suspended' : 'active';
    await api.patch(`/restaurant/staff/${member.id}`, { status: next });
    await load();
}

onMounted(load);
</script>

<template>
    <RestaurantLayout v-slot="{ darkTheme }">
        <h2 class="text-xl font-bold">{{ t('rest.nav.staff') }}</h2>
        <div v-if="message" class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2 text-xs text-emerald-800">{{ message }}</div>
        <div v-if="error" class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-2 text-xs text-red-800">{{ error }}</div>

        <form class="mt-6 grid gap-3 rounded-2xl border p-5 sm:grid-cols-5" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'" @submit.prevent="addStaff">
            <input v-model="inviteForm.name" type="text" required placeholder="Full Name" class="rounded-xl border border-(--ros-border) px-3 py-2 text-xs" />
            <input v-model="inviteForm.email" type="email" required placeholder="Email" class="rounded-xl border border-(--ros-border) px-3 py-2 text-xs" />
            <input v-model="inviteForm.password" type="password" required minlength="8" placeholder="Temp Password (8+ chars)" class="rounded-xl border border-(--ros-border) px-3 py-2 text-xs" />
            <select v-model="inviteForm.role_name" class="rounded-xl border border-(--ros-border) px-3 py-2 text-xs">
                <option v-for="r in roles" :key="r.id" :value="r.name">{{ r.name }}</option>
            </select>
            <button type="submit" class="inline-flex items-center justify-center gap-1.5 rounded-xl bg-(--ros-primary) px-4 py-2 text-xs font-semibold text-white">
                <UserPlus class="h-3.5 w-3.5" />
                <span>Add Staff</span>
            </button>
        </form>

        <div class="mt-6 overflow-x-auto rounded-2xl border" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
            <table class="min-w-full divide-y divide-(--ros-border) text-xs">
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
                        <td class="px-4 py-3 font-mono">{{ m.role?.name }}</td>
                        <td class="px-4 py-3 font-mono">{{ m.status }}</td>
                        <td class="px-4 py-3 text-end">
                            <button type="button" class="rounded-lg border border-(--ros-border) px-2.5 py-1 font-semibold" @click="toggleStatus(m)">
                                {{ m.status === 'active' ? 'Suspend' : 'Activate' }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </RestaurantLayout>
</template>
