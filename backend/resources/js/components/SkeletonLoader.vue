<script setup lang="ts">
import { computed } from 'vue';

interface Props {
    variant?: 'cards' | 'table' | 'kpis' | 'detail' | 'kitchen' | 'pos';
    count?: number;
    columns?: 2 | 3 | 4;
    dark?: boolean;
}

const props = withDefaults(defineProps<Props>(), {
    variant: 'cards',
    count: 4,
    columns: 4,
    dark: false,
});

const shimmerClass = computed(() => (props.dark ? 'ros-skeleton-dark' : 'ros-skeleton'));
const cardShellClass = computed(() =>
    props.dark
        ? 'ros-glass-dark border border-white/10'
        : 'ros-glass border border-white/60 dark:border-slate-800 dark:bg-slate-900/75'
);

const gridColsClass = computed(() => {
    if (props.columns === 2) return 'grid gap-6 md:grid-cols-2';
    if (props.columns === 3) return 'grid gap-6 sm:grid-cols-2 lg:grid-cols-3';
    return 'grid gap-6 sm:grid-cols-2 lg:grid-cols-4';
});
</script>

<template>
    <div data-skeleton-loader role="status" aria-busy="true" aria-label="Loading content" class="w-full">
        <!-- Cards Grid Skeleton -->
        <div v-if="variant === 'cards'" :class="gridColsClass">
            <div v-for="n in count" :key="n" class="rounded-3xl p-6 space-y-5" :class="cardShellClass">
                <div class="flex items-start justify-between gap-3">
                    <div class="flex items-center gap-3.5">
                        <div class="h-12 w-12 shrink-0 rounded-2xl" :class="shimmerClass" />
                        <div class="space-y-2">
                            <div class="h-4 w-28 rounded-full" :class="shimmerClass" />
                            <div class="h-3 w-20 rounded-full" :class="shimmerClass" />
                        </div>
                    </div>
                    <div class="h-6 w-16 rounded-full" :class="shimmerClass" />
                </div>
                <div class="space-y-2.5 pt-1">
                    <div class="h-3 w-full rounded-full" :class="shimmerClass" />
                    <div class="h-3 w-5/6 rounded-full" :class="shimmerClass" />
                    <div class="h-3 w-2/3 rounded-full" :class="shimmerClass" />
                </div>
                <div class="grid grid-cols-2 gap-3 pt-2">
                    <div class="h-10 rounded-2xl" :class="shimmerClass" />
                    <div class="h-10 rounded-2xl" :class="shimmerClass" />
                </div>
            </div>
        </div>

        <!-- KPI Dashboard Skeleton -->
        <div v-else-if="variant === 'kpis'" class="space-y-6">
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <div v-for="n in count" :key="n" class="rounded-3xl p-6 space-y-4" :class="cardShellClass">
                    <div class="flex items-center justify-between">
                        <div class="h-3 w-24 rounded-full" :class="shimmerClass" />
                        <div class="h-9 w-9 rounded-2xl" :class="shimmerClass" />
                    </div>
                    <div class="h-8 w-28 rounded-xl" :class="shimmerClass" />
                </div>
            </div>
            <div class="grid gap-6 lg:grid-cols-2">
                <div v-for="b in 2" :key="b" class="rounded-3xl p-6 space-y-4" :class="cardShellClass">
                    <div class="h-4 w-40 rounded-full" :class="shimmerClass" />
                    <div v-for="r in 4" :key="r" class="flex items-center justify-between gap-4 py-1">
                        <div class="h-3.5 w-1/2 rounded-full" :class="shimmerClass" />
                        <div class="h-6 w-20 rounded-full" :class="shimmerClass" />
                    </div>
                </div>
            </div>
        </div>

        <!-- Table / List Rows Skeleton -->
        <div v-else-if="variant === 'table'" class="rounded-3xl p-5 sm:p-6 space-y-4" :class="cardShellClass">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200/50 pb-4 dark:border-slate-800">
                <div class="h-4 w-36 rounded-full" :class="shimmerClass" />
                <div class="h-8 w-28 rounded-full" :class="shimmerClass" />
            </div>
            <div v-for="row in count" :key="row" class="flex items-center justify-between gap-4 py-2">
                <div class="flex min-w-0 flex-1 items-center gap-3">
                    <div class="h-9 w-9 shrink-0 rounded-xl" :class="shimmerClass" />
                    <div class="min-w-0 flex-1 space-y-2">
                        <div class="h-3.5 w-44 max-w-full rounded-full" :class="shimmerClass" />
                        <div class="h-2.5 w-28 rounded-full" :class="shimmerClass" />
                    </div>
                </div>
                <div class="hidden h-6 w-20 rounded-full sm:block" :class="shimmerClass" />
                <div class="h-8 w-20 shrink-0 rounded-xl" :class="shimmerClass" />
            </div>
        </div>

        <!-- Detail / Menu Showcase Skeleton -->
        <div v-else-if="variant === 'detail'" class="space-y-6">
            <div class="rounded-3xl p-6 space-y-5" :class="cardShellClass">
                <div class="flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-3.5">
                        <div class="h-14 w-14 rounded-2xl" :class="shimmerClass" />
                        <div class="space-y-2">
                            <div class="h-5 w-44 rounded-full" :class="shimmerClass" />
                            <div class="h-3 w-32 rounded-full" :class="shimmerClass" />
                        </div>
                    </div>
                    <div class="flex gap-2">
                        <div class="h-8 w-20 rounded-full" :class="shimmerClass" />
                        <div class="h-8 w-20 rounded-full" :class="shimmerClass" />
                    </div>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div v-for="item in 4" :key="item" class="overflow-hidden rounded-2xl p-4 space-y-3 border border-slate-200/40 dark:border-slate-800">
                        <div class="aspect-video w-full rounded-xl" :class="shimmerClass" />
                        <div class="flex justify-between gap-3">
                            <div class="h-4 w-36 rounded-full" :class="shimmerClass" />
                            <div class="h-4 w-16 rounded-full" :class="shimmerClass" />
                        </div>
                        <div class="h-3 w-4/5 rounded-full" :class="shimmerClass" />
                    </div>
                </div>
            </div>
        </div>

        <!-- Kitchen Display Ticket Columns Skeleton -->
        <div v-else-if="variant === 'kitchen'" class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
            <div v-for="col in 4" :key="col" class="rounded-3xl p-5 space-y-4" :class="cardShellClass">
                <div class="flex items-center justify-between">
                    <div class="h-6 w-24 rounded-full" :class="shimmerClass" />
                    <div class="h-6 w-12 rounded-full" :class="shimmerClass" />
                </div>
                <div v-for="line in 4" :key="line" class="flex items-center justify-between gap-2 py-1">
                    <div class="h-3.5 w-3/4 rounded-full" :class="shimmerClass" />
                    <div class="h-5 w-10 rounded-lg" :class="shimmerClass" />
                </div>
                <div class="h-11 w-full rounded-2xl pt-2" :class="shimmerClass" />
            </div>
        </div>

        <!-- POS Terminal Product Grid Skeleton -->
        <div v-else-if="variant === 'pos'" class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
            <div v-for="n in count" :key="n" class="rounded-2xl p-3 space-y-3" :class="cardShellClass">
                <div class="aspect-[4/3] w-full rounded-xl" :class="shimmerClass" />
                <div class="h-3.5 w-3/4 rounded-full" :class="shimmerClass" />
                <div class="flex items-center justify-between">
                    <div class="h-4 w-16 rounded-full" :class="shimmerClass" />
                    <div class="h-7 w-7 rounded-lg" :class="shimmerClass" />
                </div>
            </div>
        </div>
    </div>
</template>
