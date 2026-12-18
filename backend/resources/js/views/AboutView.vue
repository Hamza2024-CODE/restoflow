<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Database, Globe, ShieldCheck } from 'lucide-vue-next';
import PublicLayout from '@/components/PublicLayout.vue';
import DeveloperProfileCard from '@/components/DeveloperProfileCard.vue';
import AppDownloadSection from '@/components/AppDownloadSection.vue';
import { useScrollEffects } from '@/composables/useScrollEffects';

const { t } = useI18n();
const aboutRoot = ref<HTMLElement | null>(null);
useScrollEffects(aboutRoot);
</script>

<template>
    <PublicLayout>
        <div ref="aboutRoot" class="relative overflow-hidden">
            <div class="pointer-events-none absolute -top-24 start-1/3 h-96 w-96 rounded-full bg-blue-400/20 blur-3xl" />
            <div class="pointer-events-none absolute top-44 end-1/4 h-80 w-80 rounded-full bg-cyan-400/15 blur-3xl" />

            <section class="relative w-full px-6 pt-28 pb-12 sm:px-10 lg:px-16">
                <div class="scroll-reveal">
                    <h1 class="text-3xl font-bold tracking-tight text-(--ros-text-primary) sm:text-5xl">{{ t('public.about_title') }}</h1>
                    <p class="mt-3 max-w-2xl text-base text-(--ros-text-secondary)">{{ t('public.about_subtitle') }}</p>
                </div>

                <div class="scroll-stagger-group mt-8 grid w-full gap-6 md:grid-cols-3">
                    <div class="ros-glass scroll-stagger-item rounded-3xl p-6 transition hover:-translate-y-1">
                        <span class="inline-flex h-10 w-10 items-center justify-center rounded-2xl bg-blue-500/15 text-(--ros-primary)">
                            <Database class="h-5 w-5" />
                        </span>
                        <h2 class="mt-4 text-base font-bold">{{ t('public.about_pillars.workspace_title') }}</h2>
                        <p class="mt-2 text-xs leading-relaxed text-(--ros-text-secondary)">
                            {{ t('public.about_pillars.workspace_desc') }}
                        </p>
                    </div>
                    <div class="ros-glass scroll-stagger-item rounded-3xl p-6 transition hover:-translate-y-1">
                        <span class="inline-flex h-10 w-10 items-center justify-center rounded-2xl bg-emerald-500/15 text-(--ros-success)">
                            <ShieldCheck class="h-5 w-5" />
                        </span>
                        <h2 class="mt-4 text-base font-bold">{{ t('public.about_pillars.reliability_title') }}</h2>
                        <p class="mt-2 text-xs leading-relaxed text-(--ros-text-secondary)">
                            {{ t('public.about_pillars.reliability_desc') }}
                        </p>
                    </div>
                    <div class="ros-glass scroll-stagger-item rounded-3xl p-6 transition hover:-translate-y-1">
                        <span class="inline-flex h-10 w-10 items-center justify-center rounded-2xl bg-cyan-500/15 text-(--ros-info)">
                            <Globe class="h-5 w-5" />
                        </span>
                        <h2 class="mt-4 text-base font-bold">{{ t('public.about_pillars.languages_title') }}</h2>
                        <p class="mt-2 text-xs leading-relaxed text-(--ros-text-secondary)">
                            {{ t('public.about_pillars.languages_desc') }}
                        </p>
                    </div>
                </div>
            </section>

            <div class="scroll-reveal">
                <DeveloperProfileCard />
            </div>
            <div class="scroll-reveal w-full px-6 py-12 sm:px-10 lg:px-16">
                <AppDownloadSection />
            </div>
        </div>
    </PublicLayout>
</template>
