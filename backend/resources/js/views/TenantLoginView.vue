<script setup lang="ts">
import { onMounted, onUnmounted, ref } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import gsap from 'gsap';
import { AlertCircle, ArrowLeft, CheckCircle2, Eye, EyeOff, KeyRound, ShieldCheck, Sparkles, Utensils } from 'lucide-vue-next';
import BrandLogo from '@/components/BrandLogo.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import { api } from '@/services/api';
import { useAuthStore } from '@/stores/auth';

const { t } = useI18n();
const router = useRouter();
const auth = useAuthStore();

const email = ref('');
const password = ref('');
const showPassword = ref(false);
const error = ref<string | null>(null);
const loading = ref(false);
const rootEl = ref<HTMLElement | null>(null);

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

let loginCtx: gsap.Context | null = null;

onMounted(() => {
    const reduced = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    if (!reduced && rootEl.value && rootEl.value.querySelector('.login-reveal')) {
        loginCtx = gsap.context(() => {
            gsap.from('.login-reveal', { y: 20, opacity: 0, duration: 0.6, stagger: 0.08, ease: 'power3.out' });
        }, rootEl.value);
    }
});

onUnmounted(() => loginCtx?.revert());
</script>

<template>
    <div ref="rootEl" class="grid min-h-screen w-full bg-white lg:grid-cols-12">
        <!-- Left Full-Height Culinary Editorial Showcase -->
        <aside class="relative hidden flex-col justify-between overflow-hidden bg-[#0F172A] p-10 text-white lg:col-span-6 lg:flex xl:p-14">
            <img
                src="/images/dish-lamb-platter.jpg"
                alt="Hospitality Showcase"
                class="pointer-events-none absolute inset-0 h-full w-full object-cover opacity-35"
            />
            <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-[#0F172A] via-[#0F172A]/80 to-[#0F172A]/45" />

            <div class="relative z-10 flex items-center justify-between">
                <RouterLink to="/" class="rounded-full bg-white/95 px-4 py-2 shadow-md">
                    <BrandLogo />
                </RouterLink>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-teal-400/35 bg-teal-500/15 px-3.5 py-1.5 text-xs font-semibold text-teal-300">
                    <Sparkles class="h-3.5 w-3.5" />
                    RestoFlow Portal
                </span>
            </div>

            <div class="login-reveal relative z-10 max-w-xl space-y-6">
                <h2 class="text-4xl font-extrabold leading-tight tracking-tight text-white xl:text-5xl">
                    {{ t('home.headline') }}
                </h2>
                <p class="text-base leading-relaxed text-slate-300">
                    {{ t('auth.tenant_subtitle') }}
                </p>
                <div class="grid gap-3 pt-2 sm:grid-cols-2">
                    <div class="flex items-center gap-3 rounded-2xl border border-white/10 bg-white/5 p-3.5 backdrop-blur-xs">
                        <CheckCircle2 class="h-5 w-5 shrink-0 text-emerald-400" />
                        <span class="text-xs font-medium text-slate-200">Menu Studio & QR Tables</span>
                    </div>
                    <div class="flex items-center gap-3 rounded-2xl border border-white/10 bg-white/5 p-3.5 backdrop-blur-xs">
                        <ShieldCheck class="h-5 w-5 shrink-0 text-sky-400" />
                        <span class="text-xs font-medium text-slate-200">POS, KDS & Invoices</span>
                    </div>
                </div>
            </div>

            <p class="relative z-10 font-mono text-xs text-slate-400">
                Built by Hamza Boubakar Seddik · Algeria · 2026
            </p>
        </aside>

        <!-- Right Full-Height Interactive Sign-In Canvas -->
        <div class="flex flex-col justify-between bg-(--ros-bg-light) px-6 py-6 sm:px-12 lg:col-span-6 lg:px-16">
            <header class="flex items-center justify-between gap-3">
                <RouterLink
                    to="/"
                    class="inline-flex items-center gap-2 rounded-full border border-(--ros-border) bg-white px-4 py-2 text-xs font-semibold text-(--ros-text-primary) shadow-2xs transition hover:border-(--ros-primary)"
                >
                    <ArrowLeft class="h-3.5 w-3.5 rtl:rotate-180" />
                    <span>{{ t('nav.home') }}</span>
                </RouterLink>
                <LocaleSwitcher />
            </header>

            <main class="login-reveal mx-auto my-auto w-full max-w-md py-10">
                <div class="rounded-3xl border border-(--ros-border) bg-white p-7 shadow-xl shadow-slate-900/5 sm:p-9">
                    <div class="flex items-center gap-3.5">
                        <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-teal-600 text-white shadow-md shadow-teal-600/20">
                            <KeyRound class="h-6 w-6" :stroke-width="1.9" />
                        </span>
                        <div>
                            <h1 class="text-xl font-bold text-(--ros-text-primary)">{{ t('auth.tenant_title') }}</h1>
                            <p class="mt-0.5 text-xs text-(--ros-text-secondary)">{{ t('auth.tenant_subtitle') }}</p>
                        </div>
                    </div>

                    <div v-if="error" class="mt-5 flex items-start gap-2.5 rounded-2xl border border-red-200 bg-red-50 p-3.5 text-xs text-red-700">
                        <AlertCircle class="mt-0.5 h-4 w-4 shrink-0 text-(--ros-danger)" />
                        <span>{{ error }}</span>
                    </div>

                    <form class="mt-7 space-y-5" @submit.prevent="submit">
                        <div>
                            <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.email') }}</label>
                            <input
                                v-model="email"
                                type="email"
                                required
                                autocomplete="email"
                                class="mt-1.5 w-full rounded-2xl border border-(--ros-border) bg-(--ros-bg-light) px-4 py-3 text-sm transition focus:border-teal-600 focus:bg-white focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.password') }}</label>
                            <div class="relative mt-1.5">
                                <input
                                    v-model="password"
                                    :type="showPassword ? 'text' : 'password'"
                                    required
                                    autocomplete="current-password"
                                    class="w-full rounded-2xl border border-(--ros-border) bg-(--ros-bg-light) py-3 ps-4 pe-11 text-sm transition focus:border-teal-600 focus:bg-white focus:outline-none"
                                />
                                <button
                                    type="button"
                                    class="absolute end-3 top-3 text-(--ros-text-secondary) hover:text-(--ros-text-primary)"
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
                            class="w-full rounded-full bg-[#0F172A] px-5 py-3.5 text-sm font-bold text-white shadow-md transition hover:bg-slate-800 disabled:opacity-60"
                        >
                            {{ loading ? t('auth.loading') : t('auth.submit_login') }}
                        </button>
                    </form>

                    <div class="mt-6 flex items-center justify-between border-t border-(--ros-border) pt-5 text-xs">
                        <RouterLink
                            to="/register"
                            class="inline-flex items-center gap-1.5 font-bold text-teal-700 hover:underline"
                        >
                            <Utensils class="h-3.5 w-3.5" />
                            <span>{{ t('nav.register') }}</span>
                        </RouterLink>
                        <RouterLink
                            to="/developer/login"
                            class="inline-flex items-center gap-1 font-medium text-(--ros-text-secondary) hover:text-(--ros-text-primary)"
                        >
                            <ShieldCheck class="h-3.5 w-3.5" />
                            <span>{{ t('nav.developer_portal') }}</span>
                        </RouterLink>
                    </div>
                </div>
            </main>

            <footer class="text-center text-[11px] text-(--ros-text-secondary)">
                Restaurant OS · RestoFlow
            </footer>
        </div>
    </div>
</template>
