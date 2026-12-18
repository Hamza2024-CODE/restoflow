<script setup lang="ts">
import { reactive, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { AlertCircle, Building2 } from 'lucide-vue-next';
import BrandLogo from '@/components/BrandLogo.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import { api } from '@/services/api';
import { useAuthStore } from '@/stores/auth';

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();

const form = reactive({
    owner_name: '',
    owner_email: '',
    owner_phone: '',
    restaurant_name: '',
    city: '',
    plan_code: (route.query.plan as string) || 'free_trial',
    billing_cycle: (route.query.cycle as string) || 'monthly',
    password: '',
    password_confirmation: '',
});

const error = ref<string | null>(null);
const loading = ref(false);

async function submit(): Promise<void> {
    error.value = null;
    loading.value = true;
    try {
        const { data } = await api.post('/auth/register-restaurant', {
            ...form,
            locale: locale.value,
        });

        auth.setTenantSession({
            token: data.token,
            user: data.user,
            restaurant: data.restaurant,
            role: 'restaurant_owner',
            permissions: [],
            memberships: [
                {
                    restaurant_id: data.restaurant.id,
                    restaurant_slug: data.restaurant.slug,
                    restaurant_name: data.restaurant.name,
                    restaurant_status: data.restaurant.status,
                    role: 'restaurant_owner',
                },
            ],
        });

        await router.push('/app');
    } catch (err: any) {
        const firstFieldErr = err?.response?.data?.errors
            ? Object.values(err.response.data.errors).flat()[0]
            : null;
        error.value = (firstFieldErr as string) || err?.response?.data?.message || 'Registration failed.';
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
            <div class="w-full max-w-lg rounded-2xl border border-(--ros-border) bg-white p-6 sm:p-8">
                <div class="flex items-center gap-2.5">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-(--ros-primary) text-white">
                        <Building2 class="h-5 w-5" :stroke-width="1.8" />
                    </span>
                    <div>
                        <h1 class="text-lg font-bold text-(--ros-text-primary)">{{ t('auth.register_title') }}</h1>
                        <p class="text-xs text-(--ros-text-secondary)">{{ t('auth.register_subtitle') }}</p>
                    </div>
                </div>

                <div v-if="error" class="mt-4 flex items-start gap-2 rounded-xl border border-red-200 bg-red-50 p-3 text-xs text-red-700">
                    <AlertCircle class="mt-0.5 h-4 w-4 shrink-0 text-(--ros-danger)" />
                    <span>{{ error }}</span>
                </div>

                <form class="mt-6 grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.restaurant_name') }}</label>
                        <input v-model="form.restaurant_name" type="text" required class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2 text-sm focus:border-(--ros-primary) focus:outline-none" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.owner_name') }}</label>
                        <input v-model="form.owner_name" type="text" required class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2 text-sm focus:border-(--ros-primary) focus:outline-none" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.owner_phone') }}</label>
                        <input v-model="form.owner_phone" type="tel" required class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2 text-sm focus:border-(--ros-primary) focus:outline-none" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.email') }}</label>
                        <input v-model="form.owner_email" type="email" required class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2 text-sm focus:border-(--ros-primary) focus:outline-none" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.city') }}</label>
                        <input v-model="form.city" type="text" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2 text-sm focus:border-(--ros-primary) focus:outline-none" />
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.plan') }}</label>
                        <select v-model="form.plan_code" class="mt-1.5 w-full rounded-xl border border-(--ros-border) bg-white px-3.5 py-2 text-sm focus:border-(--ros-primary) focus:outline-none">
                            <option value="free_trial">Free Trial</option>
                            <option value="basic">Basic</option>
                            <option value="professional">Professional</option>
                            <option value="enterprise">Enterprise</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.password') }}</label>
                        <input v-model="form.password" type="password" required minlength="10" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2 text-sm focus:border-(--ros-primary) focus:outline-none" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.password_confirm') }}</label>
                        <input v-model="form.password_confirmation" type="password" required minlength="10" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3.5 py-2 text-sm focus:border-(--ros-primary) focus:outline-none" />
                    </div>
                    <div class="sm:col-span-2">
                        <button
                            type="submit"
                            :disabled="loading"
                            class="w-full rounded-xl bg-(--ros-primary) px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-(--ros-primary-hover) disabled:opacity-60"
                        >
                            {{ loading ? t('auth.loading') : t('auth.submit_register') }}
                        </button>
                    </div>
                </form>
            </div>
        </main>
    </div>
</template>
