<script setup lang="ts">
import PublicLayout from '@/components/PublicLayout.vue';
import AppDownloadSection from '@/components/AppDownloadSection.vue';
import DeveloperProfileCard from '@/components/DeveloperProfileCard.vue';
</script>

<template>
    <PublicLayout>
        <div class="w-full px-6 pt-28 pb-16 sm:px-10 lg:px-16">
            <AppDownloadSection />
        </div>
        <DeveloperProfileCard />
    </PublicLayout>
</template>
