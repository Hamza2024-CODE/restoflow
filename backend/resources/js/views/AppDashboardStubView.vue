<script setup lang="ts">
import { onMounted } from 'vue';
import { useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { Building2, LogOut } from 'lucide-vue-next';
import BrandLogo from '@/components/BrandLogo.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import { useAuthStore } from '@/stores/auth';

const { t } = useI18n();
const router = useRouter();
const auth = useAuthStore();

onMounted(async () => {
    try {
        await auth.fetchTenantContext();
    } catch {
        await auth.logoutTenant();
        await router.push('/login');
    }
});

async function handleLogout(): Promise<void> {
    await auth.logoutTenant();
    await router.push('/login');
}
</script>

<template>
    <div class="min-h-screen bg-(--ros-bg-light)">
        <header class="border-b border-(--ros-border) bg-white">
            <div class="mx-auto flex max-w-6xl items-center justify-between px-4 py-3.5 sm:px-6">
                <BrandLogo />
                <div class="flex items-center gap-3">
                    <LocaleSwitcher />
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-lg border border-(--ros-border) px-3 py-1.5 text-xs font-semibold text-(--ros-text-primary) hover:bg-slate-50"
                        @click="handleLogout"
                    >
                        <LogOut class="h-4 w-4" />
                        <span>{{ t('nav.logout') }}</span>
                    </button>
                </div>
            </div>
        </header>

        <main class="mx-auto max-w-6xl px-4 py-8 sm:px-6">
            <div class="flex items-center gap-3">
                <Building2 class="h-6 w-6 text-(--ros-primary)" />
                <h1 class="text-2xl font-bold text-(--ros-text-primary)">{{ t('dashboard.tenant_heading') }}</h1>
            </div>

            <div class="mt-6 grid gap-5 md:grid-cols-3">
                <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                    <p class="text-xs font-medium text-(--ros-text-secondary)">{{ t('dashboard.active_restaurant') }}</p>
                    <p class="mt-1 text-lg font-bold text-(--ros-text-primary)">{{ auth.activeRestaurant?.name ?? '...' }}</p>
                    <p class="mt-1 font-mono text-xs text-(--ros-text-secondary)">{{ auth.activeRestaurant?.slug }}</p>
                </div>
                <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                    <p class="text-xs font-medium text-(--ros-text-secondary)">{{ t('dashboard.role') }}</p>
                    <p class="mt-1 font-mono text-base font-semibold text-(--ros-text-primary)">{{ auth.activeRole ?? '...' }}</p>
                </div>
                <div class="rounded-2xl border border-(--ros-border) bg-white p-5">
                    <p class="text-xs font-medium text-(--ros-text-secondary)">{{ t('dashboard.status') }}</p>
                    <p class="mt-1 font-mono text-base font-semibold text-(--ros-primary)">{{ auth.activeRestaurant?.status ?? '...' }}</p>
                </div>
            </div>

            <div class="mt-6 rounded-2xl border border-(--ros-border) bg-white p-6">
                <h2 class="text-sm font-semibold text-(--ros-text-primary)">{{ t('dashboard.permissions') }}</h2>
                <div class="mt-3 flex flex-wrap gap-2">
                    <span
                        v-for="perm in auth.tenantPermissions"
                        :key="perm"
                        class="rounded-md bg-slate-100 px-2.5 py-1 font-mono text-xs text-(--ros-text-primary)"
                    >
                        {{ perm }}
                    </span>
                </div>
            </div>
        </main>
    </div>
</template>
