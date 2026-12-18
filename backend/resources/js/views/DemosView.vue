<script setup lang="ts">
import { computed, nextTick, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Box, Camera, Clock, ExternalLink, MapPin, Monitor, Phone, Smartphone, Tablet, Utensils } from 'lucide-vue-next';
import Dish3DViewer from '@/components/menu/Dish3DViewer.vue';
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
    model_3d_path?: string | null;
    model_3d_config?: {
        auto_rotate?: boolean;
        camera_orbit?: string;
        scale?: number;
    } | null;
    images?: Array<{ path: string; is_primary?: boolean }>;
    variations: Array<{ id: number; name: LocalizedText; price_minor: number }>;
    extras: Array<{ id: number; name: LocalizedText; price_minor: number }>;
}

interface DemoRestaurant {
    id: number;
    name: string;
    slug: string;
    city: string | null;
    address_line?: string | null;
    phone?: string | null;
    secondary_phone?: string | null;
    currency_code: string;
    translations: Record<string, { name?: string; description?: string }> | null;
    categories: Array<{ id: number; name: LocalizedText; description: LocalizedText; products: DemoProduct[] }>;
}

function productPhotoUrl(product: DemoProduct, idx: number): string {
    const raw = product.images?.[0]?.path;
    if (raw) {
        if (raw.startsWith('http://') || raw.startsWith('https://') || raw.startsWith('/')) return raw;
        return `/storage/${raw}`;
    }
    return idx % 2 === 0 ? '/images/dish-lamb-platter.jpg' : '/images/dish-mezze-feast.jpg';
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
const modalViewMode = ref<'3d' | 'photo'>('photo');

function openDemoProduct(product: DemoProduct, index: number): void {
    selectedProduct.value = product;
    modalViewMode.value = product.model_3d_path ? '3d' : 'photo';
    selectedProductIndex.value = index;
}

const selectedProductIndex = ref(0);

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

            <div v-if="!loading && restaurants.length > 1" class="mt-6 flex flex-wrap gap-2">
                <button
                    v-for="rest in restaurants"
                    :key="rest.id"
                    type="button"
                    class="rounded-full px-4 py-2 text-xs font-bold transition"
                    :class="
                        activeRestaurant?.id === rest.id
                            ? 'bg-[#0F172A] text-white shadow-sm'
                            : 'ros-glass-pill text-(--ros-text-primary) hover:border-(--ros-primary)'
                    "
                    @click="selectedRestaurantId = rest.id; selectedCategoryId = null"
                >
                    {{ rest.translations?.[locale]?.name || rest.name }}
                </button>
            </div>

            <div
                v-if="loading === false && activeRestaurant"
                class="ros-glass scroll-reveal mx-auto mt-6 rounded-3xl p-6 transition-all"
                :class="viewportMode === 'mobile' ? 'max-w-sm' : viewportMode === 'tablet' ? 'max-w-2xl' : 'w-full'"
            >
                <div class="flex flex-wrap items-center justify-between gap-4 border-b border-(--ros-border) pb-5">
                    <div class="flex items-center gap-3">
                        <span class="flex h-11 w-11 items-center justify-center rounded-xl bg-blue-50 text-(--ros-primary)">
                            <Utensils class="h-5 w-5" />
                        </span>
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <h2 class="text-lg font-bold text-(--ros-text-primary)">
                                    {{ activeRestaurant.translations?.[locale]?.name || activeRestaurant.name }}
                                </h2>
                                <RouterLink
                                    :to="`/m/${activeRestaurant.slug}`"
                                    class="inline-flex items-center gap-1 rounded-full bg-(--ros-primary)/15 px-2.5 py-0.5 text-[11px] font-bold text-(--ros-primary) hover:bg-(--ros-primary) hover:text-white"
                                >
                                    <ExternalLink class="h-3 w-3" />
                                    <span>{{ t('rest.dashboard_kpis.open_public_site') }}</span>
                                </RouterLink>
                            </div>
                            <p class="mt-0.5 text-xs text-(--ros-text-secondary)">
                                {{ activeRestaurant.translations?.[locale]?.description }}
                                <span v-if="activeRestaurant.address_line || activeRestaurant.city" class="ms-2 inline-flex items-center gap-1">
                                    <MapPin class="h-3 w-3" />
                                    {{ [activeRestaurant.address_line, activeRestaurant.city].filter(Boolean).join(', ') }}
                                </span>
                                <span v-if="activeRestaurant.phone" class="ms-2 inline-flex items-center gap-1 font-mono">
                                    <Phone class="h-3 w-3" />
                                    {{ activeRestaurant.phone }}
                                </span>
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
                                @click="openDemoProduct(product, pIdx)"
                            >
                                <div class="relative">
                                    <img
                                        :src="productPhotoUrl(product, pIdx)"
                                        :alt="pick(product.name)"
                                        class="aspect-video w-full object-cover"
                                    />
                                    <span
                                        v-if="product.model_3d_path"
                                        class="absolute top-2.5 end-2.5 inline-flex items-center gap-1 rounded-full bg-slate-950/80 px-2.5 py-1 text-[10px] font-bold text-teal-300 backdrop-blur-xs"
                                    >
                                        <Box class="h-3 w-3" /> {{ t('dish3d.badge_3d') }}
                                    </span>
                                </div>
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
                <div class="ros-glass max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-3xl p-6">
                    <div class="flex items-start justify-between gap-3">
                        <h3 class="text-lg font-bold text-(--ros-text-primary)">{{ pick(selectedProduct.name) }}</h3>
                        <span
                            v-if="selectedProduct.model_3d_path"
                            class="inline-flex shrink-0 items-center gap-1 rounded-full bg-teal-500/15 px-2.5 py-1 text-[10px] font-bold text-teal-700"
                        >
                            <Box class="h-3 w-3" /> {{ t('dish3d.badge_3d') }}
                        </span>
                    </div>

                    <div class="mt-3 flex flex-wrap items-center gap-2">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-semibold transition"
                            :class="modalViewMode === '3d' ? 'bg-(--ros-primary) text-white' : 'border border-(--ros-border) bg-white text-(--ros-text-primary)'"
                            @click="modalViewMode = '3d'"
                        >
                            <Box class="h-3.5 w-3.5" /> {{ t('dish3d.view_3d') }}
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-semibold transition"
                            :class="modalViewMode === 'photo' ? 'bg-(--ros-primary) text-white' : 'border border-(--ros-border) bg-white text-(--ros-text-primary)'"
                            @click="modalViewMode = 'photo'"
                        >
                            <Camera class="h-3.5 w-3.5" /> {{ t('dish3d.view_photo') }}
                        </button>
                    </div>

                    <Dish3DViewer
                        v-if="modalViewMode === '3d'"
                        class="mt-3"
                        :model-url="selectedProduct.model_3d_path"
                        :poster-url="productPhotoUrl(selectedProduct, selectedProductIndex)"
                        :title="pick(selectedProduct.name)"
                        :auto-rotate="selectedProduct.model_3d_config?.auto_rotate ?? true"
                    />
                    <img
                        v-else
                        :src="productPhotoUrl(selectedProduct, selectedProductIndex)"
                        :alt="pick(selectedProduct.name)"
                        class="mt-3 aspect-video w-full rounded-2xl object-cover"
                    />

                    <p class="mt-3 text-xs text-(--ros-text-secondary)">{{ pick(selectedProduct.description) }}</p>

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
