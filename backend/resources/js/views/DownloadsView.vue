<script setup lang="ts">
import { ref } from 'vue';
import PublicLayout from '@/components/PublicLayout.vue';
import AppDownloadSection from '@/components/AppDownloadSection.vue';
import DeveloperProfileCard from '@/components/DeveloperProfileCard.vue';
import { useScrollEffects } from '@/composables/useScrollEffects';

const downloadsRoot = ref<HTMLElement | null>(null);
useScrollEffects(downloadsRoot);
</script>

<template>
    <PublicLayout>
        <div ref="downloadsRoot" class="relative overflow-hidden">
            <div class="pointer-events-none absolute -top-24 start-1/3 h-96 w-96 rounded-full bg-teal-400/15 blur-3xl" />
            <div class="scroll-reveal relative w-full px-6 pt-28 pb-16 sm:px-10 lg:px-16">
                <AppDownloadSection />
            </div>
            <div class="scroll-reveal">
                <DeveloperProfileCard />
            </div>
        </div>
    </PublicLayout>
</template>
