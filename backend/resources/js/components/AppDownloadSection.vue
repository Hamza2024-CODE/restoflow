<script setup lang="ts">
import { onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Apple, CheckCircle2, ChefHat, Download, Info, Share, Smartphone, Store } from 'lucide-vue-next';
import { api } from '@/services/api';
import { usePwaInstall } from '@/composables/usePwaInstall';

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
const apps = ref<AppArtifact[]>([]);
const loading = ref(true);
const showIosSteps = ref(false);
const { canPromptNativeInstall, isIos, isStandalone, installOutcome, promptInstall } = usePwaInstall();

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

async function handleIosOrPwaInstall(): Promise<void> {
    await promptInstall();
    if (!canPromptNativeInstall.value) {
        showIosSteps.value = true;
    }
}
</script>

<template>
    <section class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
        <div class="rounded-3xl border border-(--ros-border) bg-white p-6 sm:p-10">
            <div class="flex flex-wrap items-end justify-between gap-4 border-b border-(--ros-border) pb-6">
                <div>
                    <span class="inline-flex items-center gap-2 rounded-full border border-sky-200 bg-sky-50 px-3 py-1 text-xs font-semibold text-(--ros-primary)">
                        <Smartphone class="h-3.5 w-3.5" />
                        <span>{{ t('downloads.badge') }}</span>
                    </span>
                    <h2 class="mt-3 text-2xl font-bold tracking-tight text-(--ros-text-primary) sm:text-3xl">{{ t('downloads.title') }}</h2>
                    <p class="mt-1.5 max-w-2xl text-sm text-(--ros-text-secondary)">{{ t('downloads.subtitle') }}</p>
                </div>

                <div class="flex flex-wrap gap-2.5">
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl bg-(--ros-bg-dark) px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800"
                        @click="handleIosOrPwaInstall"
                    >
                        <Apple class="h-4 w-4" />
                        <span>{{ isStandalone ? t('downloads.installed') : t('downloads.install_ios_pwa') }}</span>
                    </button>
                </div>
            </div>

            <div
                v-if="showIosSteps || installOutcome === 'ios_guide' || isIos"
                class="mt-6 rounded-2xl border border-blue-200 bg-blue-50/70 p-4 text-xs text-slate-800"
            >
                <div class="flex items-start gap-2.5">
                    <Share class="mt-0.5 h-4 w-4 shrink-0 text-(--ros-primary)" />
                    <div class="space-y-1">
                        <p class="font-bold">{{ t('downloads.ios_guide_title') }}</p>
                        <p>{{ t('downloads.ios_guide_steps') }}</p>
                    </div>
                </div>
            </div>

            <div v-if="loading" class="py-10 text-center text-sm text-(--ros-text-secondary)">Loading apps...</div>

            <div v-else class="mt-6 grid gap-6 md:grid-cols-2">
                <article
                    v-for="appItem in apps"
                    :key="appItem.slug"
                    class="flex flex-col justify-between rounded-2xl border border-(--ros-border) bg-(--ros-bg-light) p-6"
                >
                    <div>
                        <div class="flex items-start justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <span class="flex h-12 w-12 items-center justify-center rounded-2xl bg-(--ros-primary) text-white">
                                    <Store v-if="appItem.slug === 'restaurant-manager'" class="h-6 w-6" />
                                    <ChefHat v-else class="h-6 w-6" />
                                </span>
                                <div>
                                    <h3 class="text-lg font-bold text-(--ros-text-primary)">{{ appItem.name }}</h3>
                                    <p class="font-mono text-xs text-(--ros-text-secondary)">{{ appItem.package_id }} · v{{ appItem.version }}</p>
                                </div>
                            </div>

                            <span
                                class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                                :class="
                                    appItem.apk_available
                                        ? 'border-emerald-200 bg-emerald-50 text-emerald-700'
                                        : 'border-amber-200 bg-amber-50 text-amber-800'
                                "
                            >
                                <CheckCircle2 v-if="appItem.apk_available" class="h-3 w-3" />
                                <Info v-else class="h-3 w-3" />
                                {{ appItem.apk_available ? t('downloads.apk_ready') : t('downloads.apk_source_ready') }}
                            </span>
                        </div>

                        <div class="mt-4 flex flex-wrap gap-1.5">
                            <span
                                v-for="role in appItem.supported_roles"
                                :key="role"
                                class="rounded-lg border border-(--ros-border) bg-white px-2.5 py-1 font-mono text-[11px] text-(--ros-text-secondary)"
                            >
                                {{ role }}
                            </span>
                        </div>

                        <p class="mt-3 font-mono text-[11px] text-(--ros-text-secondary)">
                            Flutter Project: <span class="text-(--ros-text-primary)">{{ appItem.source_path }}</span> · Android SDK {{ appItem.min_android_sdk }}+ · iOS PWA
                        </p>
                    </div>

                    <div class="mt-5 flex flex-wrap gap-2.5 border-t border-(--ros-border) pt-4">
                        <a
                            v-if="appItem.apk_available && appItem.download_url"
                            :href="appItem.download_url"
                            class="inline-flex flex-1 items-center justify-center gap-2 rounded-xl bg-(--ros-primary) px-4 py-2.5 text-xs font-semibold text-white transition hover:bg-(--ros-primary-hover)"
                        >
                            <Download class="h-4 w-4" />
                            <span>{{ t('downloads.download_apk') }}</span>
                        </a>
                        <button
                            v-else
                            type="button"
                            disabled
                            class="inline-flex flex-1 cursor-not-allowed items-center justify-center gap-2 rounded-xl border border-(--ros-border) bg-white px-4 py-2.5 text-xs font-semibold text-(--ros-text-secondary)"
                        >
                            <Download class="h-4 w-4" />
                            <span>{{ t('downloads.apk_pending_build') }}</span>
                        </button>

                        <button
                            type="button"
                            class="inline-flex items-center justify-center gap-2 rounded-xl border border-(--ros-border) bg-white px-4 py-2.5 text-xs font-semibold text-(--ros-text-primary) hover:border-(--ros-primary)"
                            @click="handleIosOrPwaInstall"
                        >
                            <Apple class="h-4 w-4" />
                            <span>{{ t('downloads.open_pwa') }}</span>
                        </button>
                    </div>
                </article>
            </div>
        </div>
    </section>
</template>
