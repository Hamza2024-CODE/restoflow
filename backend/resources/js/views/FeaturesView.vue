<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useScrollEffects } from '@/composables/useScrollEffects';
import { BarChart3, ChefHat, Layers, Monitor, QrCode, Receipt, ShieldCheck, Smartphone } from 'lucide-vue-next';
import PublicLayout from '@/components/PublicLayout.vue';
import DeveloperProfileCard from '@/components/DeveloperProfileCard.vue';

const { t, tm } = useI18n();
const featRoot = ref<HTMLElement | null>(null);
const featureIcons = [Layers, QrCode, ChefHat, Receipt, Smartphone, Monitor, BarChart3, ShieldCheck];
useScrollEffects(featRoot);
</script>

<template>
    <PublicLayout>
        <section ref="featRoot" class="w-full bg-gradient-to-br from-slate-50 via-blue-50/40 to-teal-50/40 px-6 pt-28 pb-16 sm:px-10 lg:px-16">
            <div class="scroll-reveal max-w-3xl">
                <h1 class="text-3xl font-bold tracking-tight text-(--ros-text-primary) sm:text-5xl">{{ t('public.features_title') }}</h1>
                <p class="mt-3 text-base leading-relaxed text-(--ros-text-secondary) sm:text-lg">{{ t('public.features_subtitle') }}</p>
            </div>

            <div class="scroll-stagger-group mt-10 grid w-full gap-6 sm:grid-cols-2 lg:grid-cols-4">
                <article
                    v-for="(item, idx) in (tm('public.features_items') as Array<{ title: string; desc: string }>)"
                    :key="idx"
                    class="scroll-stagger-item ros-glass rounded-3xl p-6 transition hover:-translate-y-1"
                >
                    <span class="inline-flex h-11 w-11 items-center justify-center rounded-2xl bg-teal-50 text-teal-700">
                        <component :is="featureIcons[idx % featureIcons.length]" class="h-5 w-5" :stroke-width="1.8" />
                    </span>
                    <h2 class="mt-4 text-base font-bold text-(--ros-text-primary)">{{ item.title }}</h2>
                    <p class="mt-2 text-xs leading-relaxed text-(--ros-text-secondary)">{{ item.desc }}</p>
                </article>
            </div>
        </section>

        <DeveloperProfileCard />
    </PublicLayout>
</template>
