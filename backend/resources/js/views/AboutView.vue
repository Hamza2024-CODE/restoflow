<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { Database, Globe, ShieldCheck } from 'lucide-vue-next';
import PublicLayout from '@/components/PublicLayout.vue';
import DeveloperProfileCard from '@/components/DeveloperProfileCard.vue';
import AppDownloadSection from '@/components/AppDownloadSection.vue';

const { t } = useI18n();
</script>

<template>
    <PublicLayout>
        <section class="w-full px-6 pt-28 pb-12 sm:px-10 lg:px-16">
            <h1 class="text-3xl font-bold tracking-tight text-(--ros-text-primary) sm:text-5xl">{{ t('public.about_title') }}</h1>
            <p class="mt-3 max-w-2xl text-base text-(--ros-text-secondary)">{{ t('public.about_subtitle') }}</p>

            <div class="mt-8 grid w-full gap-6 md:grid-cols-3">
                <div class="rounded-3xl border border-(--ros-border) bg-white p-6">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-2xl bg-blue-50 text-(--ros-primary)">
                        <Database class="h-5 w-5" />
                    </span>
                    <h2 class="mt-4 text-base font-bold">{{ t('public.about_pillars.workspace_title') }}</h2>
                    <p class="mt-2 text-xs leading-relaxed text-(--ros-text-secondary)">
                        {{ t('public.about_pillars.workspace_desc') }}
                    </p>
                </div>
                <div class="rounded-3xl border border-(--ros-border) bg-white p-6">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-2xl bg-emerald-50 text-(--ros-success)">
                        <ShieldCheck class="h-5 w-5" />
                    </span>
                    <h2 class="mt-4 text-base font-bold">{{ t('public.about_pillars.reliability_title') }}</h2>
                    <p class="mt-2 text-xs leading-relaxed text-(--ros-text-secondary)">
                        {{ t('public.about_pillars.reliability_desc') }}
                    </p>
                </div>
                <div class="rounded-3xl border border-(--ros-border) bg-white p-6">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-2xl bg-cyan-50 text-(--ros-info)">
                        <Globe class="h-5 w-5" />
                    </span>
                    <h2 class="mt-4 text-base font-bold">{{ t('public.about_pillars.languages_title') }}</h2>
                    <p class="mt-2 text-xs leading-relaxed text-(--ros-text-secondary)">
                        {{ t('public.about_pillars.languages_desc') }}
                    </p>
                </div>
            </div>
        </section>

        <DeveloperProfileCard />
        <div class="w-full px-6 py-12 sm:px-10 lg:px-16">
            <AppDownloadSection />
        </div>
    </PublicLayout>
</template>
