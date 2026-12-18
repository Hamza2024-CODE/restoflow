<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { ChefHat, Download, Smartphone, Store } from 'lucide-vue-next';
import { api } from '@/services/api';
import { usePwaInstall } from '@/composables/usePwaInstall';
import SkeletonLoader from '@/components/SkeletonLoader.vue';

interface AppArtifact {
    slug: string;
    name: string;
    package_id: string;
    version: string;
    min_android_sdk: number;
    apk_available: boolean;
    status: string;
    download_url: string | null;
    size_bytes: number | null;
    sha256: string | null;
    source_path: string;
    pwa_start_url: string;
    ios_support: string;
    supported_roles: string[];
}

const { t } = useI18n();
const router = useRouter();
const apps = ref<AppArtifact[]>([]);
const loading = ref(true);
const { canPromptNativeInstall, isStandalone, promptInstall } = usePwaInstall();

onMounted(async () => {
    try {
        const res = await api.get<{ data: AppArtifact[] }>('/public/apps');
        apps.value = res.data.data;
    } catch {
        apps.value = [];
    } finally {
        loading.value = false;
    }
});

async function handleAppAction(appItem: AppArtifact): Promise<void> {
    if (canPromptNativeInstall.value) {
        await promptInstall();
        return;
    }
    await router.push(appItem.pwa_start_url || '/login');
}
</script>

<template>
    <section data-app-downloads class="relative w-full">
        <div class="ros-glass relative w-full overflow-hidden rounded-[2rem] p-6 sm:p-10 lg:p-12">
            <!-- Subtle Atmospheric Glows -->
            <div class="pointer-events-none absolute -top-24 start-1/4 h-72 w-72 rounded-full bg-teal-400/20 blur-3xl" />
            <div class="pointer-events-none absolute -bottom-24 end-1/4 h-72 w-72 rounded-full bg-blue-500/20 blur-3xl" />

            <!-- Minimal Centered Header (Zero Technical Clutter) -->
            <div class="relative z-10 flex flex-col items-center text-center">
                <span class="ros-glass-pill inline-flex items-center gap-2 rounded-full px-4 py-1.5 text-xs font-semibold text-(--ros-primary)">
                    <Smartphone class="h-3.5 w-3.5" />
                    <span>{{ t('downloads.badge') }}</span>
                </span>
                <h2 class="mt-4 text-2xl font-extrabold tracking-tight text-(--ros-text-primary) sm:text-4xl">
                    {{ t('downloads.title') }}
                </h2>
            </div>

            <div v-if="loading" class="relative z-10 mt-10 lg:mx-auto lg:max-w-5xl">
                <SkeletonLoader variant="cards" :columns="2" :count="2" />
            </div>

            <div v-else class="relative z-10 mt-10 grid gap-6 md:grid-cols-2 lg:mx-auto lg:max-w-5xl">
                <article
                    v-for="appItem in apps"
                    :key="appItem.slug"
                    class="ros-glass group flex flex-col justify-between gap-7 rounded-3xl bg-white/75 p-6 transition duration-300 hover:-translate-y-1 hover:bg-white/90 sm:p-8"
                >
                    <div class="flex items-start justify-between gap-4">
                        <div class="flex items-center gap-4">
                            <span
                                class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl shadow-lg transition duration-300 group-hover:scale-105"
                                :class="
                                    appItem.slug === 'restaurant-manager'
                                        ? 'bg-gradient-to-br from-teal-500 to-blue-600 text-white shadow-blue-500/25'
                                        : 'bg-gradient-to-br from-slate-800 to-slate-950 text-teal-300 shadow-slate-950/25'
                                "
                            >
                                <Store v-if="appItem.slug === 'restaurant-manager'" class="h-7 w-7" :stroke-width="1.8" />
                                <ChefHat v-else class="h-7 w-7" :stroke-width="1.8" />
                            </span>

                            <div>
                                <h3 class="text-xl font-extrabold tracking-tight text-(--ros-text-primary)">
                                    {{ appItem.name }}
                                </h3>
                                <p class="mt-1 text-xs font-medium text-(--ros-text-secondary)">
                                    {{
                                        appItem.slug === 'restaurant-manager'
                                            ? t('downloads.manager_label')
                                            : t('downloads.kitchen_label')
                                    }}
                                </p>
                            </div>
                        </div>

                        <span
                            class="inline-flex shrink-0 items-center gap-1.5 rounded-full border px-3 py-1 text-[11px] font-bold"
                            :class="
                                appItem.apk_available
                                    ? 'border-emerald-500/25 bg-emerald-500/10 text-emerald-700'
                                    : 'border-sky-500/25 bg-sky-500/10 text-(--ros-primary)'
                            "
                        >
                            <span
                                class="h-1.5 w-1.5 rounded-full"
                                :class="appItem.apk_available ? 'bg-emerald-500' : 'bg-(--ros-primary)'"
                            />
                            <span>
                                {{
                                    isStandalone
                                        ? t('downloads.installed')
                                        : appItem.apk_available
                                          ? t('downloads.ready_badge')
                                          : t('downloads.webapp_badge')
                                }}
                            </span>
                        </span>
                    </div>

                    <!-- Honest Direct Android & iOS Actions -->
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <a
                            v-if="appItem.apk_available && appItem.download_url"
                            :href="appItem.download_url"
                            download
                            class="inline-flex items-center justify-center gap-2.5 rounded-2xl bg-[#0F172A] px-5 py-3.5 text-sm font-bold text-white shadow-md shadow-slate-950/15 transition hover:bg-teal-600"
                        >
                            <svg class="h-4 w-4 shrink-0 fill-current text-emerald-400" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M17.6 9.48l1.84-3.18c.16-.31.04-.69-.26-.85a.637.637 0 0 0-.83.22l-1.88 3.24a11.43 11.43 0 0 0-8.94 0L5.65 5.67a.643.643 0 0 0-.87-.2c-.28.18-.37.54-.22.83L6.4 9.48A10.78 10.78 0 0 0 1 18h22a10.78 10.78 0 0 0-5.4-8.52zM7 15.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5zm10 0a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5z" />
                            </svg>
                            <span>{{ t('downloads.android_btn') }}</span>
                            <Download class="h-3.5 w-3.5 opacity-80" />
                        </a>

                        <button
                            v-else
                            type="button"
                            class="inline-flex items-center justify-center gap-2.5 rounded-2xl bg-[#0F172A] px-5 py-3.5 text-sm font-bold text-white shadow-md shadow-slate-950/15 transition hover:bg-teal-600"
                            @click="handleAppAction(appItem)"
                        >
                            <svg class="h-4 w-4 shrink-0 fill-current text-emerald-400" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M17.6 9.48l1.84-3.18c.16-.31.04-.69-.26-.85a.637.637 0 0 0-.83.22l-1.88 3.24a11.43 11.43 0 0 0-8.94 0L5.65 5.67a.643.643 0 0 0-.87-.2c-.28.18-.37.54-.22.83L6.4 9.48A10.78 10.78 0 0 0 1 18h22a10.78 10.78 0 0 0-5.4-8.52zM7 15.25a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5zm10 0a1.25 1.25 0 1 1 0-2.5 1.25 1.25 0 0 1 0 2.5z" />
                            </svg>
                            <span>{{ t('downloads.android_webapp_btn') }}</span>
                        </button>

                        <button
                            type="button"
                            class="ros-glass-pill inline-flex items-center justify-center gap-2.5 rounded-2xl px-5 py-3.5 text-sm font-bold text-(--ros-text-primary) transition hover:bg-white"
                            @click="handleAppAction(appItem)"
                        >
                            <svg class="h-4 w-4 shrink-0 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M18.71 19.5c-.83 1.24-1.71 2.45-3.05 2.47-1.34.03-1.77-.79-3.29-.79-1.53 0-2 .77-3.27.82-1.31.05-2.3-1.32-3.14-2.53C4.25 17 2.94 12.45 4.7 9.39c.87-1.52 2.43-2.48 4.12-2.51 1.28-.02 2.5.87 3.29.87.78 0 2.26-1.07 3.81-.91.65.03 2.47.26 3.64 1.98-.09.06-2.17 1.28-2.15 3.81.03 3.02 2.65 4.03 2.68 4.04-.03.07-.42 1.44-1.38 2.83M15.97 6.33c.64-.78 1.08-1.86.96-2.94-.93.04-2.05.62-2.71 1.4-.58.68-1.1 1.78-.96 2.84 1.04.08 2.07-.52 2.71-1.3" />
                            </svg>
                            <span>{{ t('downloads.ios_btn') }}</span>
                        </button>
                    </div>
                </article>
            </div>
        </div>
    </section>
</template>
