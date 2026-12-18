<script setup lang="ts">
import { ref } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { AlertCircle, ShieldCheck } from 'lucide-vue-next';
import BrandLogo from '@/components/BrandLogo.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import { api } from '@/services/api';
import { useAuthStore } from '@/stores/auth';

const { t } = useI18n();
const router = useRouter();
const auth = useAuthStore();

const step = ref<'credentials' | 'mfa_setup' | 'mfa_challenge'>('credentials');
const email = ref('');
const password = ref('');
const mfaCode = ref('');
const challengeToken = ref('');
const setupSecret = ref('');
const recoveryCodes = ref<string[]>([]);
const error = ref<string | null>(null);
const loading = ref(false);

async function submitCredentials(): Promise<void> {
    error.value = null;
    loading.value = true;
    try {
        const { data } = await api.post('/developer/auth/login', {
            email: email.value,
            password: password.value,
        });

        challengeToken.value = data.challenge_token;
        if (data.requires_mfa_setup && data.mfa_setup) {
            setupSecret.value = data.mfa_setup.secret;
            step.value = 'mfa_setup';
        } else {
            step.value = 'mfa_challenge';
        }
    } catch (err: any) {
        error.value = err?.response?.data?.message || 'Authentication failed.';
    } finally {
        loading.value = false;
    }
}

async function submitMfaSetup(): Promise<void> {
    error.value = null;
    loading.value = true;
    try {
        const { data } = await api.post(
            '/developer/auth/mfa/setup',
            { secret: setupSecret.value, code: mfaCode.value },
            { headers: { Authorization: `Bearer ${challengeToken.value}` } }
        );
        recoveryCodes.value = data.recovery_codes;
        mfaCode.value = '';
        step.value = 'mfa_challenge';
    } catch (err: any) {
        error.value = err?.response?.data?.message || 'Invalid MFA setup code.';
    } finally {
        loading.value = false;
    }
}

async function submitMfaVerify(): Promise<void> {
    error.value = null;
    loading.value = true;
    try {
        const { data } = await api.post(
            '/developer/auth/mfa/verify',
            { code: mfaCode.value },
            { headers: { Authorization: `Bearer ${challengeToken.value}` } }
        );

        auth.setDeveloperSession({
            token: data.token,
            user: data.user,
            permissions: data.permissions,
        });

        await router.push('/developer');
    } catch (err: any) {
        error.value = err?.response?.data?.message || 'Invalid verification code.';
    } finally {
        loading.value = false;
    }
}
</script>

<template>
    <div class="flex min-h-screen flex-col bg-(--ros-bg-dark) text-slate-100">
        <header class="mx-auto flex w-full max-w-5xl items-center justify-between px-4 py-5 sm:px-6">
            <RouterLink to="/" class="rounded-lg bg-white px-2.5 py-1.5"><BrandLogo /></RouterLink>
            <div class="text-(--ros-text-primary)"><LocaleSwitcher /></div>
        </header>

        <main class="flex flex-1 items-center justify-center px-4 py-8">
            <div class="w-full max-w-md rounded-2xl border border-slate-700 bg-slate-900 p-6 shadow-xl sm:p-8">
                <div class="flex items-center gap-3">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-500/15 text-(--ros-primary)">
                        <ShieldCheck class="h-5 w-5" :stroke-width="1.8" />
                    </span>
                    <div>
                        <h1 class="text-lg font-bold text-white">{{ t('auth.developer_title') }}</h1>
                        <p class="text-xs text-slate-400">{{ t('auth.developer_subtitle') }}</p>
                    </div>
                </div>

                <div v-if="error" class="mt-4 flex items-start gap-2 rounded-xl border border-red-500/40 bg-red-950/60 p-3 text-xs text-red-200">
                    <AlertCircle class="mt-0.5 h-4 w-4 shrink-0 text-(--ros-danger)" />
                    <span>{{ error }}</span>
                </div>

                <form v-if="step === 'credentials'" class="mt-6 space-y-4" @submit.prevent="submitCredentials">
                    <div>
                        <label class="block text-xs font-semibold text-slate-300">{{ t('auth.email') }}</label>
                        <input v-model="email" type="email" required class="mt-1.5 w-full rounded-xl border border-slate-700 bg-(--ros-bg-dark) px-3.5 py-2.5 text-sm text-white focus:border-(--ros-primary) focus:outline-none" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-300">{{ t('auth.password') }}</label>
                        <input v-model="password" type="password" required class="mt-1.5 w-full rounded-xl border border-slate-700 bg-(--ros-bg-dark) px-3.5 py-2.5 text-sm text-white focus:border-(--ros-primary) focus:outline-none" />
                    </div>
                    <button type="submit" :disabled="loading" class="w-full rounded-xl bg-(--ros-primary) px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-(--ros-primary-hover) disabled:opacity-60">
                        {{ loading ? t('auth.loading') : t('auth.submit_login') }}
                    </button>
                </form>

                <form v-else-if="step === 'mfa_setup'" class="mt-6 space-y-4" @submit.prevent="submitMfaSetup">
                    <div class="rounded-xl border border-amber-500/30 bg-amber-500/10 p-3.5 text-xs text-amber-200">
                        <p class="font-semibold">{{ t('auth.mfa_setup_title') }}</p>
                        <p class="mt-1 text-amber-100/80">{{ t('auth.mfa_setup_desc') }}</p>
                        <div class="mt-3 rounded-lg bg-(--ros-bg-dark) p-2.5 font-mono text-xs text-amber-300">
                            {{ t('auth.mfa_secret_label') }}: {{ setupSecret }}
                        </div>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-300">{{ t('auth.mfa_code') }}</label>
                        <input v-model="mfaCode" type="text" required autocomplete="one-time-code" class="mt-1.5 w-full rounded-xl border border-slate-700 bg-(--ros-bg-dark) px-3.5 py-2.5 font-mono text-sm tracking-widest text-white focus:border-(--ros-primary) focus:outline-none" />
                    </div>
                    <button type="submit" :disabled="loading" class="w-full rounded-xl bg-(--ros-primary) px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-(--ros-primary-hover) disabled:opacity-60">
                        {{ loading ? t('auth.loading') : t('auth.submit_mfa') }}
                    </button>
                </form>

                <form v-else class="mt-6 space-y-4" @submit.prevent="submitMfaVerify">
                    <div v-if="recoveryCodes.length > 0" class="rounded-xl border border-emerald-500/30 bg-emerald-950/50 p-3 text-xs text-emerald-200">
                        <p class="font-semibold">Recovery Codes (save now):</p>
                        <p class="mt-1 font-mono">{{ recoveryCodes.join('  ') }}</p>
                    </div>
                    <div>
                        <label class="block text-xs font-semibold text-slate-300">{{ t('auth.mfa_code') }}</label>
                        <input v-model="mfaCode" type="text" required autocomplete="one-time-code" class="mt-1.5 w-full rounded-xl border border-slate-700 bg-(--ros-bg-dark) px-3.5 py-2.5 font-mono text-sm tracking-widest text-white focus:border-(--ros-primary) focus:outline-none" />
                    </div>
                    <button type="submit" :disabled="loading" class="w-full rounded-xl bg-(--ros-primary) px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-(--ros-primary-hover) disabled:opacity-60">
                        {{ loading ? t('auth.loading') : t('auth.submit_mfa') }}
                    </button>
                </form>
            </div>
        </main>
    </div>
</template>
