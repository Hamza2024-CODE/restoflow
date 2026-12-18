<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Clock, Monitor, Smartphone, Tablet, Utensils } from 'lucide-vue-next';
import PublicLayout from '@/components/PublicLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { useScrollEffects } from '@/composables/useScrollEffects';
import { api } from '@/services/api';
import type { LocaleCode, LocalizedText } from '@/types';

interface DemoProduct {
    id: number;
    uuid: string;
    name: LocalizedText;
    description: LocalizedText;
    base_price_minor: number;
    prep_time_minutes: number | null;
    tags: string[];
    variations: Array<{ id: number; name: LocalizedText; price_minor: number }>;
    extras: Array<{ id: number; name: LocalizedText; price_minor: number }>;
}

interface DemoRestaurant {
    id: number;
    name: string;
    slug: string;
    city: string | null;
    currency_code: string;
    translations: Record<string, { name?: string; description?: string }> | null;
    categories: Array<{ id: number; name: LocalizedText; description: LocalizedText; products: DemoProduct[] }>;
}

const { t, locale } = useI18n();
const demosRoot = ref<HTMLElement | null>(null);
const { refresh } = useScrollEffects(demosRoot);
const restaurants = ref<DemoRestaurant[]>([]);
const loading = ref(true);
const selectedRestaurantId = ref<number | null>(null);
const selectedCategoryId = ref<number | null>(null);
const viewportMode = ref<'mobile' | 'tablet' | 'desktop'>('desktop');
const selectedProduct = ref<DemoProduct | null>(null);

const activeRestaurant = computed(() =>
    restaurants.value.find((r) => r.id === selectedRestaurantId.value) ?? restaurants.value[0] ?? null
);

const visibleCategories = computed(() => {
    if (!activeRestaurant.value) return [];
    if (!selectedCategoryId.value) return activeRestaurant.value.categories;
    return activeRestaurant.value.categories.filter((c) => c.id === selectedCategoryId.value);
});

function pick(map: LocalizedText | undefined): string {
    if (!map) return '';
    const loc = locale.value as LocaleCode;
    return map[loc] || map.en || map.fr || map.ar || '';
}

function formatPrice(minor: number, currency: string): string {
    return `${(minor / 100).toLocaleString(locale.value, { minimumFractionDigits: 2, maximumFractionDigits: 2 })} ${currency}`;
}

onMounted(async () => {
    try {
        const { data } = await api.get<{ data: DemoRestaurant[] }>('/public/demos');
        restaurants.value = data.data;
        if (data.data.length > 0) {
            selectedRestaurantId.value = data.data[0].id;
        }
        await nextTick();
        refresh();
    } catch {
        restaurants.value = [];
    } finally {
        loading.value = false;
    }
});
</script>

<template>
    <PublicLayout>
        <div ref="demosRoot" class="relative overflow-hidden">
            <div class="pointer-events-none absolute -top-24 start-1/4 h-96 w-96 rounded-full bg-blue-400/20 blur-3xl" />
            <div class="pointer-events-none absolute top-72 end-1/6 h-80 w-80 rounded-full bg-amber-300/20 blur-3xl" />

            <section class="relative w-full px-6 pt-28 pb-16 sm:px-10 lg:px-16">
                <div class="scroll-reveal flex flex-wrap items-end justify-between gap-4">
                    <div>
                        <h1 class="text-3xl font-bold tracking-tight text-(--ros-text-primary)">{{ t('public.demos_title') }}</h1>
                        <p class="mt-2 text-sm text-(--ros-text-secondary)">{{ t('public.demos_subtitle') }}</p>
                    </div>

                    <div class="ros-glass-pill inline-flex items-center gap-1 rounded-full p-1">
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-xs font-semibold"
                        :class="viewportMode === 'mobile' ? 'bg-(--ros-primary) text-white' : 'text-(--ros-text-secondary)'"
                        @click="viewportMode = 'mobile'"
                    >
                        <Smartphone class="h-3.5 w-3.5" />
                        <span>{{ t('public.viewport_mobile') }}</span>
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-xs font-semibold"
                        :class="viewportMode === 'tablet' ? 'bg-(--ros-primary) text-white' : 'text-(--ros-text-secondary)'"
                        @click="viewportMode = 'tablet'"
                    >
                        <Tablet class="h-3.5 w-3.5" />
                        <span>{{ t('public.viewport_tablet') }}</span>
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1 rounded-lg px-3 py-1.5 text-xs font-semibold"
                        :class="viewportMode === 'desktop' ? 'bg-(--ros-primary) text-white' : 'text-(--ros-text-secondary)'"
                        @click="viewportMode = 'desktop'"
                    >
                        <Monitor class="h-3.5 w-3.5" />
                        <span>{{ t('public.viewport_full') }}</span>
                    </button>
                </div>
            </div>

            <SkeletonLoader v-if="loading" variant="detail" class="mt-8" />

            <div
                v-else-if="activeRestaurant"
                class="ros-glass scroll-reveal mx-auto mt-8 rounded-3xl p-6 transition-all"
                :class="viewportMode === 'mobile' ? 'max-w-sm' : viewportMode === 'tablet' ? 'max-w-2xl' : 'w-full'"
            >
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-(--ros-border) pb-5">
                    <div class="flex items-center gap-3">
                        <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-50 text-(--ros-primary)">
                            <Utensils class="h-5 w-5" />
                        </span>
                        <div>
                            <h2 class="text-lg font-bold text-(--ros-text-primary)">
                                {{ activeRestaurant.translations?.[locale]?.name || activeRestaurant.name }}
                            </h2>
                            <p class="text-xs text-(--ros-text-secondary)">
                                {{ activeRestaurant.translations?.[locale]?.description }} — {{ activeRestaurant.city }}
                            </p>
                        </div>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <button
                            type="button"
                            class="rounded-full px-3 py-1.5 text-xs font-semibold"
                            :class="selectedCategoryId === null ? 'bg-(--ros-primary) text-white' : 'bg-slate-100 text-(--ros-text-secondary)'"
                            @click="selectedCategoryId = null"
                        >
                            {{ t('public.all_categories') }}
                        </button>
                        <button
                            v-for="cat in activeRestaurant.categories"
                            :key="cat.id"
                            type="button"
                            class="rounded-full px-3 py-1.5 text-xs font-semibold"
                            :class="selectedCategoryId === cat.id ? 'bg-(--ros-primary) text-white' : 'bg-slate-100 text-(--ros-text-secondary)'"
                            @click="selectedCategoryId = cat.id"
                        >
                            {{ pick(cat.name) }}
                        </button>
                    </div>
                </div>

                <div class="mt-6 space-y-8">
                    <div v-for="category in visibleCategories" :key="category.id">
                        <h3 class="text-base font-bold text-(--ros-text-primary)">{{ pick(category.name) }}</h3>
                        <p class="text-xs text-(--ros-text-secondary)">{{ pick(category.description) }}</p>

                        <div
                            class="mt-4 grid gap-4"
                            :class="viewportMode === 'mobile' ? 'grid-cols-1' : 'sm:grid-cols-2'"
                        >
                            <button
                                v-for="(product, pIdx) in category.products"
                                :key="product.id"
                                type="button"
                                class="overflow-hidden rounded-xl border border-(--ros-border) bg-(--ros-bg-light) text-start transition hover:border-(--ros-primary)"
                                @click="selectedProduct = product"
                            >
                                <img
                                    :src="pIdx % 2 === 0 ? '/images/dish-lamb-platter.jpg' : '/images/dish-mezze-feast.jpg'"
                                    :alt="pick(product.name)"
                                    class="aspect-video w-full object-cover"
                                />
                                <div class="p-4">
                                    <div class="flex items-start justify-between gap-3">
                                        <h4 class="text-sm font-bold text-(--ros-text-primary)">{{ pick(product.name) }}</h4>
                                        <span class="shrink-0 font-mono text-xs font-bold text-(--ros-primary)">
                                            {{ formatPrice(product.base_price_minor, activeRestaurant.currency_code) }}
                                        </span>
                                    </div>
                                <p class="mt-1.5 text-xs text-(--ros-text-secondary)">{{ pick(product.description) }}</p>
                                <div class="mt-3 flex flex-wrap items-center gap-2 text-[11px] text-(--ros-text-secondary)">
                                    <span v-if="product.prep_time_minutes" class="inline-flex items-center gap-1 rounded bg-white px-2 py-0.5 border border-(--ros-border)">
                                        <Clock class="h-3 w-3 text-(--ros-warning)" />
                                        {{ t('public.prep_time', { min: product.prep_time_minutes }) }}
                                    </span>
                                    <span v-for="tag in product.tags" :key="tag" class="rounded bg-white px-2 py-0.5 border border-(--ros-border) uppercase">
                                        {{ tag }}
                                    </span>
                                </div>
                                </div>
                            </button>
                        </div>
                    </div>
                </div>
            </div>

            <div v-if="selectedProduct && activeRestaurant" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-900/50 backdrop-blur-sm p-4" @click.self="selectedProduct = null">
                <div class="ros-glass w-full max-w-md rounded-3xl p-6">
                    <h3 class="text-lg font-bold text-(--ros-text-primary)">{{ pick(selectedProduct.name) }}</h3>
                    <p class="mt-2 text-xs text-(--ros-text-secondary)">{{ pick(selectedProduct.description) }}</p>

                    <div v-if="selectedProduct.variations.length" class="mt-4">
                        <h4 class="text-xs font-bold uppercase text-(--ros-text-secondary)">{{ t('public.variations') }}</h4>
                        <ul class="mt-2 space-y-1.5 text-xs">
                            <li v-for="v in selectedProduct.variations" :key="v.id" class="flex justify-between rounded-lg border border-(--ros-border) px-3 py-2">
                                <span>{{ pick(v.name) }}</span>
                                <span class="font-mono font-semibold">{{ formatPrice(v.price_minor, activeRestaurant.currency_code) }}</span>
                            </li>
                        </ul>
                    </div>

                    <div v-if="selectedProduct.extras.length" class="mt-4">
                        <h4 class="text-xs font-bold uppercase text-(--ros-text-secondary)">{{ t('public.extras') }}</h4>
                        <ul class="mt-2 space-y-1.5 text-xs">
                            <li v-for="ex in selectedProduct.extras" :key="ex.id" class="flex justify-between rounded-lg border border-(--ros-border) px-3 py-2">
                                <span>{{ pick(ex.name) }}</span>
                                <span class="font-mono font-semibold">+{{ formatPrice(ex.price_minor, activeRestaurant.currency_code) }}</span>
                            </li>
                        </ul>
                    </div>

                    <button
                        type="button"
                        class="mt-6 w-full rounded-xl bg-(--ros-bg-dark) px-4 py-2.5 text-xs font-semibold text-white"
                        @click="selectedProduct = null"
                    >
                        {{ t('public.close_preview') }}
                    </button>
                </div>
            </div>
            </section>
        </div>
    </PublicLayout>
</template>
