<script setup lang="ts">
import { ref } from 'vue';
import PublicLayout from '@/components/PublicLayout.vue';
import DeveloperProfileCard from '@/components/DeveloperProfileCard.vue';
import { useScrollEffects } from '@/composables/useScrollEffects';

const creatorRoot = ref<HTMLElement | null>(null);
useScrollEffects(creatorRoot);
</script>

<template>
    <PublicLayout>
        <div ref="creatorRoot" class="relative w-full bg-[#070B16] pt-24">
            <div class="scroll-reveal">
                <DeveloperProfileCard />
            </div>
        </div>
    </PublicLayout>
</template>
