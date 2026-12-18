<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { UtensilsCrossed } from 'lucide-vue-next';

const { t } = useI18n();
</script>

<template>
    <div class="inline-flex items-center gap-2.5">
        <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-(--ros-primary) text-white">
            <UtensilsCrossed class="h-5 w-5" :stroke-width="1.8" />
        </span>
        <div class="leading-tight">
            <span class="block text-sm font-semibold tracking-tight text-(--ros-text-primary)">{{ t('brand.name') }}</span>
            <span class="block text-[11px] font-medium text-(--ros-text-secondary)">{{ t('brand.short_subtitle') }}</span>
        </div>
    </div>
</template>
