<script setup lang="ts">
import { UtensilsCrossed } from 'lucide-vue-next';
</script>

<template>
    <div class="inline-flex items-center gap-2.5">
        <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-(--ros-primary) text-white">
            <UtensilsCrossed class="h-5 w-5" :stroke-width="1.8" />
        </span>
        <div class="leading-tight">
            <span class="block text-sm font-semibold tracking-tight text-(--ros-text-primary)">Restaurant OS</span>
            <span class="block text-[11px] font-medium text-(--ros-text-secondary)">Enterprise SaaS</span>
        </div>
    </div>
</template>
