<script setup lang="ts">
import { ref } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { AlertCircle, ArrowLeft, CheckCircle2, Eye, EyeOff, KeyRound, Lock, ShieldCheck } from 'lucide-vue-next';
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
const showPassword = ref(false);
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
    <div class="grid min-h-screen w-full bg-[#090E1A] text-slate-100 lg:grid-cols-12">
        <!-- Left Executive Control Visual Column -->
        <aside class="relative hidden flex-col justify-between overflow-hidden border-e border-slate-800 bg-[#0F172A] p-12 lg:col-span-5 lg:flex">
            <img
                src="/images/hero-platform-showcase.jpg"
                alt="Platform Governance Console"
                class="pointer-events-none absolute inset-0 h-full w-full object-cover opacity-20"
            />
            <div class="pointer-events-none absolute inset-0 bg-gradient-to-br from-[#0F172A]/95 via-[#0F172A]/85 to-slate-900/90" />

            <div class="relative z-10 flex items-center justify-between">
                <RouterLink to="/" class="rounded-full bg-white px-4 py-2 shadow-lg">
                    <BrandLogo />
                </RouterLink>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-500/30 bg-emerald-500/10 px-3 py-1 text-xs font-semibold text-emerald-300">
                    <Lock class="h-3.5 w-3.5" />
                    MFA Protected
                </span>
            </div>

            <div class="relative z-10 space-y-6">
                <h2 class="text-4xl font-extrabold leading-tight text-white">
                    {{ t('auth.developer_title') }}
                </h2>
                <p class="text-sm leading-relaxed text-slate-300">
                    {{ t('auth.developer_subtitle') }}
                </p>

                <!-- Step Progress Pills -->
                <div class="space-y-3 pt-2">
                    <div
                        class="flex items-center gap-3 rounded-2xl border p-3.5"
                        :class="step === 'credentials' ? 'border-blue-500/50 bg-blue-500/10 text-white' : 'border-emerald-500/40 bg-emerald-500/10 text-emerald-200'"
                    >
                        <KeyRound class="h-4 w-4 shrink-0" />
                        <span class="text-xs font-semibold">1. Platform Owner Credentials</span>
                    </div>
                    <div
                        class="flex items-center gap-3 rounded-2xl border p-3.5"
                        :class="step !== 'credentials' ? 'border-blue-500/50 bg-blue-500/10 text-white' : 'border-slate-800 bg-slate-900/60 text-slate-400'"
                    >
                        <ShieldCheck class="h-4 w-4 shrink-0" />
                        <span class="text-xs font-semibold">2. Two-Factor TOTP Verification</span>
                    </div>
                </div>
            </div>

            <p class="relative z-10 font-mono text-xs text-slate-400">
                Built by Hamza Boubakar Seddik · RestoFlow Admin Plane
            </p>
        </aside>

        <!-- Right Interactive Developer Auth Surface -->
        <div class="flex flex-col justify-between px-6 py-6 sm:px-12 lg:col-span-7 lg:px-16">
            <header class="flex items-center justify-between gap-3">
                <RouterLink
                    to="/"
                    class="inline-flex items-center gap-2 rounded-full border border-slate-700 bg-slate-900 px-4 py-2 text-xs font-semibold text-slate-200 transition hover:border-blue-500"
                >
                    <ArrowLeft class="h-3.5 w-3.5 rtl:rotate-180" />
                    <span>{{ t('nav.home') }}</span>
                </RouterLink>
                <div class="text-(--ros-text-primary)">
                    <LocaleSwitcher />
                </div>
            </header>

            <main class="mx-auto my-auto w-full max-w-md py-10">
                <div class="rounded-3xl border border-slate-800 bg-slate-900/95 p-7 shadow-2xl sm:p-9">
                    <div class="flex items-center gap-3.5">
                        <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-(--ros-primary)/20 text-(--ros-primary)">
                            <ShieldCheck class="h-6 w-6" :stroke-width="1.9" />
                        </span>
                        <div>
                            <h1 class="text-xl font-bold text-white">{{ t('auth.developer_title') }}</h1>
                            <p class="mt-0.5 text-xs text-slate-400">{{ t('auth.developer_subtitle') }}</p>
                        </div>
                    </div>

                    <div v-if="error" class="mt-5 flex items-start gap-2.5 rounded-2xl border border-red-500/40 bg-red-950/70 p-3.5 text-xs text-red-200">
                        <AlertCircle class="mt-0.5 h-4 w-4 shrink-0 text-(--ros-danger)" />
                        <span>{{ error }}</span>
                    </div>

                    <form v-if="step === 'credentials'" class="mt-7 space-y-5" @submit.prevent="submitCredentials">
                        <div>
                            <label class="block text-xs font-semibold text-slate-300">{{ t('auth.email') }}</label>
                            <input
                                v-model="email"
                                type="email"
                                required
                                class="mt-1.5 w-full rounded-2xl border border-slate-700 bg-[#090E1A] px-4 py-3 text-sm text-white focus:border-(--ros-primary) focus:outline-none"
                            />
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-300">{{ t('auth.password') }}</label>
                            <div class="relative mt-1.5">
                                <input
                                    v-model="password"
                                    :type="showPassword ? 'text' : 'password'"
                                    required
                                    class="w-full rounded-2xl border border-slate-700 bg-[#090E1A] py-3 ps-4 pe-11 text-sm text-white focus:border-(--ros-primary) focus:outline-none"
                                />
                                <button
                                    type="button"
                                    class="absolute end-3 top-3 text-slate-400 hover:text-white"
                                    @click="showPassword = !showPassword"
                                >
                                    <EyeOff v-if="showPassword" class="h-4 w-4" />
                                    <Eye v-else class="h-4 w-4" />
                                </button>
                            </div>
                        </div>
                        <button
                            type="submit"
                            :disabled="loading"
                            class="w-full rounded-full bg-(--ros-primary) px-5 py-3.5 text-sm font-bold text-white shadow-lg shadow-blue-950/40 transition hover:bg-(--ros-primary-hover) disabled:opacity-60"
                        >
                            {{ loading ? t('auth.loading') : t('auth.submit_login') }}
                        </button>
                    </form>

                    <form v-else-if="step === 'mfa_setup'" class="mt-7 space-y-5" @submit.prevent="submitMfaSetup">
                        <div class="rounded-2xl border border-amber-500/35 bg-amber-500/10 p-4 text-xs text-amber-200">
                            <p class="font-bold">{{ t('auth.mfa_setup_title') }}</p>
                            <p class="mt-1 text-amber-100/80">{{ t('auth.mfa_setup_desc') }}</p>
                            <div class="mt-3 rounded-xl bg-[#090E1A] px-3 py-2.5 font-mono text-xs text-amber-300 select-all">
                                {{ t('auth.mfa_secret_label') }}: {{ setupSecret }}
                            </div>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-300">{{ t('auth.mfa_code') }}</label>
                            <input
                                v-model="mfaCode"
                                type="text"
                                required
                                autocomplete="one-time-code"
                                class="mt-1.5 w-full rounded-2xl border border-slate-700 bg-[#090E1A] px-4 py-3 font-mono text-sm tracking-widest text-white focus:border-(--ros-primary) focus:outline-none"
                            />
                        </div>
                        <button
                            type="submit"
                            :disabled="loading"
                            class="w-full rounded-full bg-(--ros-primary) px-5 py-3.5 text-sm font-bold text-white transition hover:bg-(--ros-primary-hover) disabled:opacity-60"
                        >
                            {{ loading ? t('auth.loading') : t('auth.submit_mfa') }}
                        </button>
                    </form>

                    <form v-else class="mt-7 space-y-5" @submit.prevent="submitMfaVerify">
                        <div v-if="recoveryCodes.length > 0" class="rounded-2xl border border-emerald-500/35 bg-emerald-950/60 p-4 text-xs text-emerald-200">
                            <p class="flex items-center gap-1.5 font-bold">
                                <CheckCircle2 class="h-4 w-4 text-emerald-400" />
                                Recovery Codes (save now):
                            </p>
                            <p class="mt-2 font-mono leading-relaxed">{{ recoveryCodes.join('  ') }}</p>
                        </div>
                        <div>
                            <label class="block text-xs font-semibold text-slate-300">{{ t('auth.mfa_code') }}</label>
                            <input
                                v-model="mfaCode"
                                type="text"
                                required
                                autocomplete="one-time-code"
                                class="mt-1.5 w-full rounded-2xl border border-slate-700 bg-[#090E1A] px-4 py-3 font-mono text-sm tracking-widest text-white focus:border-(--ros-primary) focus:outline-none"
                            />
                        </div>
                        <button
                            type="submit"
                            :disabled="loading"
                            class="w-full rounded-full bg-(--ros-primary) px-5 py-3.5 text-sm font-bold text-white transition hover:bg-(--ros-primary-hover) disabled:opacity-60"
                        >
                            {{ loading ? t('auth.loading') : t('auth.submit_mfa') }}
                        </button>
                    </form>
                </div>
            </main>

            <footer class="text-center font-mono text-[11px] text-slate-500">
                Protected Platform Plane · Two-Factor Authentication Enforced
            </footer>
        </div>
    </div>
</template>
