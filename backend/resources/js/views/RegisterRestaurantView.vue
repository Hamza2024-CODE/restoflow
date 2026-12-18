<script setup lang="ts">
import { onMounted, onUnmounted, reactive, ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import gsap from 'gsap';
import { AlertCircle, ArrowLeft, Building2, Check, Sparkles } from 'lucide-vue-next';
import BrandLogo from '@/components/BrandLogo.vue';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import { api } from '@/services/api';
import { useAuthStore } from '@/stores/auth';

const { t, tm, locale } = useI18n();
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

const planChoices = [
    { code: 'free_trial', label: 'Free Trial', tag: '14d' },
    { code: 'basic', label: 'Basic', tag: 'Bistro' },
    { code: 'professional', label: 'Professional', tag: 'Pro' },
    { code: 'enterprise', label: 'Enterprise', tag: 'Group' },
];

const error = ref<string | null>(null);
const loading = ref(false);
const rootEl = ref<HTMLElement | null>(null);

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

let regCtx: gsap.Context | null = null;

onMounted(() => {
    const reduced = typeof window !== 'undefined' && window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    if (!reduced && rootEl.value && rootEl.value.querySelector('.reg-reveal')) {
        regCtx = gsap.context(() => {
            gsap.from('.reg-reveal', { y: 18, opacity: 0, duration: 0.6, stagger: 0.08, ease: 'power3.out' });
        }, rootEl.value);
    }
});

onUnmounted(() => regCtx?.revert());
</script>

<template>
    <div ref="rootEl" class="grid min-h-screen w-full bg-white lg:grid-cols-12">
        <!-- Left Onboarding Journey Visual Panel -->
        <aside class="relative hidden flex-col justify-between overflow-hidden bg-[#0F172A] p-10 text-white lg:col-span-5 lg:flex xl:p-14">
            <img
                src="/images/signage-tv-preview.jpg"
                alt="Restaurant Setup Showcase"
                class="pointer-events-none absolute inset-0 h-full w-full object-cover opacity-35"
            />
            <div class="pointer-events-none absolute inset-0 bg-gradient-to-t from-[#0F172A] via-[#0F172A]/85 to-[#0F172A]/50" />

            <div class="relative z-10 flex items-center justify-between">
                <RouterLink to="/" class="rounded-full bg-white/95 px-4 py-2 shadow-md">
                    <BrandLogo />
                </RouterLink>
                <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-400/35 bg-emerald-500/15 px-3.5 py-1.5 text-xs font-semibold text-emerald-300">
                    <Sparkles class="h-3.5 w-3.5" />
                    {{ t('home.onboarding_title') }}
                </span>
            </div>

            <div class="reg-reveal relative z-10 space-y-5">
                <h2 class="text-3xl font-extrabold leading-tight text-white xl:text-4xl">
                    {{ t('auth.register_title') }}
                </h2>
                <p class="text-sm leading-relaxed text-slate-300">{{ t('auth.register_subtitle') }}</p>

                <div class="space-y-3 pt-2">
                    <div
                        v-for="(step, idx) in (tm('home.onboarding_steps') as Array<{ title: string; desc: string }>)"
                        :key="idx"
                        class="rounded-2xl border border-white/10 bg-white/5 p-3.5 backdrop-blur-xs"
                    >
                        <p class="text-xs font-bold text-teal-300">{{ step.title }}</p>
                        <p class="mt-0.5 text-[11px] text-slate-300">{{ step.desc }}</p>
                    </div>
                </div>
            </div>

            <p class="relative z-10 font-mono text-xs text-slate-400">
                Hamza Boubakar Seddik · Restaurant OS
            </p>
        </aside>

        <!-- Right Spacious Registration Form -->
        <div class="flex flex-col justify-between bg-(--ros-bg-light) px-6 py-6 sm:px-10 lg:col-span-7 lg:px-16">
            <header class="flex items-center justify-between gap-3">
                <RouterLink
                    to="/"
                    class="inline-flex items-center gap-2 rounded-full border border-(--ros-border) bg-white px-4 py-2 text-xs font-semibold text-(--ros-text-primary) transition hover:border-teal-600"
                >
                    <ArrowLeft class="h-3.5 w-3.5 rtl:rotate-180" />
                    <span>{{ t('nav.home') }}</span>
                </RouterLink>
                <LocaleSwitcher />
            </header>

            <main class="reg-reveal mx-auto my-auto w-full max-w-2xl py-8">
                <div class="rounded-3xl border border-(--ros-border) bg-white p-6 shadow-xl shadow-slate-900/5 sm:p-9">
                    <div class="flex items-center gap-3.5">
                        <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-teal-600 text-white shadow-md shadow-teal-600/20">
                            <Building2 class="h-6 w-6" :stroke-width="1.9" />
                        </span>
                        <div>
                            <h1 class="text-xl font-bold text-(--ros-text-primary)">{{ t('auth.register_title') }}</h1>
                            <p class="mt-0.5 text-xs text-(--ros-text-secondary)">{{ t('auth.register_subtitle') }}</p>
                        </div>
                    </div>

                    <div v-if="error" class="mt-5 flex items-start gap-2.5 rounded-2xl border border-red-200 bg-red-50 p-3.5 text-xs text-red-700">
                        <AlertCircle class="mt-0.5 h-4 w-4 shrink-0 text-(--ros-danger)" />
                        <span>{{ error }}</span>
                    </div>

                    <form class="mt-7 grid gap-4 sm:grid-cols-2" @submit.prevent="submit">
                        <div class="sm:col-span-2">
                            <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.restaurant_name') }}</label>
                            <input
                                v-model="form.restaurant_name"
                                type="text"
                                required
                                class="mt-1.5 w-full rounded-2xl border border-(--ros-border) bg-(--ros-bg-light) px-4 py-2.5 text-sm transition focus:border-teal-600 focus:bg-white focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.owner_name') }}</label>
                            <input
                                v-model="form.owner_name"
                                type="text"
                                required
                                class="mt-1.5 w-full rounded-2xl border border-(--ros-border) bg-(--ros-bg-light) px-4 py-2.5 text-sm transition focus:border-teal-600 focus:bg-white focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.owner_phone') }}</label>
                            <input
                                v-model="form.owner_phone"
                                type="tel"
                                required
                                class="mt-1.5 w-full rounded-2xl border border-(--ros-border) bg-(--ros-bg-light) px-4 py-2.5 text-sm transition focus:border-teal-600 focus:bg-white focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.email') }}</label>
                            <input
                                v-model="form.owner_email"
                                type="email"
                                required
                                class="mt-1.5 w-full rounded-2xl border border-(--ros-border) bg-(--ros-bg-light) px-4 py-2.5 text-sm transition focus:border-teal-600 focus:bg-white focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.city') }}</label>
                            <input
                                v-model="form.city"
                                type="text"
                                class="mt-1.5 w-full rounded-2xl border border-(--ros-border) bg-(--ros-bg-light) px-4 py-2.5 text-sm transition focus:border-teal-600 focus:bg-white focus:outline-none"
                            />
                        </div>

                        <!-- Interactive Pill Plan Picker -->
                        <div class="sm:col-span-2">
                            <div class="flex items-center justify-between">
                                <label class="text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.plan') }}</label>
                                <div class="inline-flex rounded-full border border-(--ros-border) bg-(--ros-bg-light) p-0.5 text-[11px] font-semibold">
                                    <button
                                        type="button"
                                        class="rounded-full px-3 py-1 transition"
                                        :class="form.billing_cycle === 'monthly' ? 'bg-[#0F172A] text-white' : 'text-(--ros-text-secondary)'"
                                        @click="form.billing_cycle = 'monthly'"
                                    >
                                        {{ t('home.billing_monthly') }}
                                    </button>
                                    <button
                                        type="button"
                                        class="rounded-full px-3 py-1 transition"
                                        :class="form.billing_cycle === 'yearly' ? 'bg-[#0F172A] text-white' : 'text-(--ros-text-secondary)'"
                                        @click="form.billing_cycle = 'yearly'"
                                    >
                                        {{ t('home.billing_yearly') }}
                                    </button>
                                </div>
                            </div>

                            <div class="mt-2 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                                <button
                                    v-for="p in planChoices"
                                    :key="p.code"
                                    type="button"
                                    class="flex flex-col items-start rounded-2xl border p-3 text-start transition"
                                    :class="
                                        form.plan_code === p.code
                                            ? 'border-teal-600 bg-teal-50/70 text-[#0F172A] ring-2 ring-teal-500/20'
                                            : 'border-(--ros-border) bg-(--ros-bg-light) text-(--ros-text-secondary) hover:bg-white'
                                    "
                                    @click="form.plan_code = p.code"
                                >
                                    <span class="flex w-full items-center justify-between text-xs font-bold">
                                        <span>{{ p.label }}</span>
                                        <Check v-if="form.plan_code === p.code" class="h-3.5 w-3.5 text-teal-600" />
                                    </span>
                                    <span class="mt-1 font-mono text-[10px] opacity-75">{{ p.tag }}</span>
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.password') }}</label>
                            <input
                                v-model="form.password"
                                type="password"
                                required
                                minlength="10"
                                class="mt-1.5 w-full rounded-2xl border border-(--ros-border) bg-(--ros-bg-light) px-4 py-2.5 text-sm transition focus:border-teal-600 focus:bg-white focus:outline-none"
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-semibold text-(--ros-text-primary)">{{ t('auth.password_confirm') }}</label>
                            <input
                                v-model="form.password_confirmation"
                                type="password"
                                required
                                minlength="10"
                                class="mt-1.5 w-full rounded-2xl border border-(--ros-border) bg-(--ros-bg-light) px-4 py-2.5 text-sm transition focus:border-teal-600 focus:bg-white focus:outline-none"
                            />
                        </div>

                        <div class="pt-2 sm:col-span-2">
                            <button
                                type="submit"
                                :disabled="loading"
                                class="w-full rounded-full bg-teal-600 px-5 py-3.5 text-sm font-bold text-white shadow-md transition hover:bg-teal-700 disabled:opacity-60"
                            >
                                {{ loading ? t('auth.loading') : t('auth.submit_register') }}
                            </button>
                        </div>
                    </form>

                    <div class="mt-6 border-t border-(--ros-border) pt-5 text-center text-xs text-(--ros-text-secondary)">
                        <RouterLink to="/login" class="font-bold text-[#0F172A] hover:text-teal-700 hover:underline">
                            {{ t('auth.tenant_title') }}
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
