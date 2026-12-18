<script setup lang="ts">
import { ref } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { AlertCircle, KeyRound } from 'lucide-vue-next';
import BrandLogo from '@/components/BrandLogo.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import { api } from '@/services/api';
import { useAuthStore } from '@/stores/auth';

const { t } = useI18n();
const router = useRouter();
const auth = useAuthStore();

const email = ref('');
const password = ref('');
const error = ref<string | null>(null);
const loading = ref(false);

async function submit(): Promise<void> {
    error.value = null;
    loading.value = true;
    try {
        const { data } = await api.post('/auth/login', {
            email: email.value,
            password: password.value,
            client_app: 'web',
        });

        auth.setTenantSession({
            token: data.token,
            user: data.user,
            restaurant: data.active_restaurant,
            role: data.active_role,
            permissions: data.permissions,
            memberships: data.memberships,
        });

        const perms: string[] = Array.isArray(data.permissions) ? data.permissions : [];
        const hasDashboard = perms.includes('restaurant.dashboard.view');
        const hasPos = perms.includes('pos.view') || perms.includes('pos.sell');
        const hasKitchen = perms.includes('kitchen.view') || perms.includes('kitchen.orders.view');

        if (!hasDashboard && hasPos) {
            await router.push('/restaurant/pos');
        } else if (!hasDashboard && hasKitchen) {
            await router.push('/restaurant/kitchen');
        } else {
            await router.push('/app');
        }
    } catch (err: any) {
        error.value = err?.response?.data?.message || 'Unable to sign in.';
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div class="flex min-h-screen flex-col bg-(--ros-bg-light)">
        <header class="mx-auto flex w-full max-w-5xl items-center justify-between px-4 py-5 sm:px-6">
            <RouterLink to="/"><BrandLogo /></RouterLink>
            <LocaleSwitcher />
        </header>

        <main class="flex flex-1 items-center justify-center px-4 py-8">
            <div class="w-full max-w-md rounded-2xl border border-(--ros-border) bg-white p-6 sm:p-8">
                <div class="flex items-center gap-2.5">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-(--ros-primary)">
                        <KeyRound class="h-5 w-5" :stroke-width="1.8" />
                    </span>
                    <div>
                        <h1 class="text-lg font-bold text-(--ros-text-primary)">{{ t('auth.tenant_title') }}</h1>
                        <p class="text-xs text-(--ros-text-secondary)">{{ t('auth.tenant_subtitle') }}</p>
                    </div>
                </div>

                <div v-if="error" class="mt-4 flex items-start gap-2 rounded-xl border border-red-200 bg-red-50 p-3 text-xs text-red-700">
                    <AlertCircle class="mt-0.5 h-4 w-4 shrink-0 text-(--ros-danger)" />
                    <span>{{ error }}</span>
                </div>

                <form class="mt-6 space-y-4" @submit.prevent="submit">
                    <div>
                        <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.email') }}</label>
                        <input
                            v-model="email"
                            type="email"
                            required
                            autocomplete="email"
                            class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2.5 text-sm focus:border-(--ros-primary) focus:outline-none"
                        />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.password') }}</label>
                        <input
                            v-model="password"
                            type="password"
                            required
                            autocomplete="current-password"
                            class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2.5 text-sm focus:border-(--ros-primary) focus:outline-none"
                        />
                    </div>
                    <button
                        type="submit"
                        :disabled="loading"
                        class="w-full rounded-xl bg-(--ros-primary) px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-(--ros-primary-hover) disabled:opacity-60"
                    >
                        {{ loading ? t('auth.loading') : t('auth.submit_login') }}
                    </button>
                </form>

                <div class="mt-5 border-t border-(--ros-border) pt-4 text-center text-xs text-(--ros-text-secondary)">
                    <RouterLink to="/register" class="font-semibold text-(--ros-primary) hover:underline">
                        {{ t('nav.register') }}
                    </RouterLink>
                </div>
            </div>
        </main>
    </div>
</template>
