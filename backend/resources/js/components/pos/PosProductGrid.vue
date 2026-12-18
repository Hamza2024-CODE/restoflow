<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Plus, Search, SlidersHorizontal, UtensilsCrossed, X } from 'lucide-vue-next';
import { formatPosMinor, type PosCatalogProduct } from '@/services/posService';
import type { LocaleCode, LocalizedText } from '@/types';

const props = defineProps<{
    products: PosCatalogProduct[];
    search: string;
    availableOnly: boolean;
    currencyCode: string;
    currencyMinorUnit: number;
    darkMode: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:search', value: string): void;
    (e: 'update:availableOnly', value: boolean): void;
    (e: 'add-product', payload: { product: PosCatalogProduct; variationId: number | null; extraSelections: Array<{ extra_id: number; quantity: number }> }): void;
}>();

const { t, locale } = useI18n();

const customizingProduct = ref<PosCatalogProduct | null>(null);
const selectedVariationId = ref<number | null>(null);
const selectedExtras = ref<Record<number, number>>({});

function pickName(map: LocalizedText | undefined | null): string {
    if (!map) return '';
    const loc = locale.value as LocaleCode;
    return map[loc] || map.en || map.fr || map.ar || '';
}

function primaryImageUrl(product: PosCatalogProduct): string | null {
    const img = product.images?.[0];
    const relPath = img?.path || img?.storage_path;
    if (!relPath) return null;
    if (relPath.startsWith('http') || relPath.startsWith('/')) return relPath;
    return `/storage/${relPath}`;
}

function handleTileClick(product: PosCatalogProduct): void {
    if (!product.is_available) return;

    const hasOptions = (product.variations?.length ?? 0) > 0 || (product.extras?.length ?? 0) > 0;
    if (!hasOptions) {
        emit('add-product', { product, variationId: null, extraSelections: [] });
        return;
    }

    customizingProduct.value = product;
    selectedVariationId.value = product.variations?.[0]?.id ?? null;
    selectedExtras.value = {};
}

function toggleExtra(extraId: number): void {
    if (selectedExtras.value[extraId]) {
        const copy = { ...selectedExtras.value };
        delete copy[extraId];
        selectedExtras.value = copy;
    } else {
        selectedExtras.value = { ...selectedExtras.value, [extraId]: 1 };
    }
}

function confirmCustomizedAdd(): void {
    if (!customizingProduct.value) return;
    const extraSelections = Object.entries(selectedExtras.value)
        .filter(([, qty]) => qty > 0)
        .map(([extraId, qty]) => ({ extra_id: Number(extraId), quantity: qty }));

    emit('add-product', {
        product: customizingProduct.value,
        variationId: selectedVariationId.value,
        extraSelections,
    });
    customizingProduct.value = null;
}
</script>

<template>
    <div class="space-y-3">
        <!-- Search & Availability Filter -->
        <div class="flex flex-wrap items-center gap-2">
            <div class="relative flex-1 min-w-52">
                <Search class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 opacity-55" />
                <input
                    :value="search"
                    type="search"
                    :placeholder="t('pos.search_placeholder')"
                    class="w-full rounded-xl border py-2.5 ps-9 pe-3 text-sm outline-none transition"
                    :class="darkMode ? 'border-slate-700 bg-slate-900 text-white focus:border-(--ros-primary)' : 'border-(--ros-border) bg-white text-slate-900 focus:border-(--ros-primary)'"
                    @input="emit('update:search', ($event.target as HTMLInputElement).value)"
                />
            </div>

            <label
                class="inline-flex min-h-10 cursor-pointer items-center gap-2 rounded-xl border px-3 text-xs font-semibold"
                :class="darkMode ? 'border-slate-700 bg-slate-900 text-slate-200' : 'border-(--ros-border) bg-white text-slate-700'"
            >
                <input
                    type="checkbox"
                    :checked="availableOnly"
                    @change="emit('update:availableOnly', ($event.target as HTMLInputElement).checked)"
                />
                <span>{{ t('pos.available_only') }}</span>
            </label>
        </div>

        <!-- Empty Catalog State -->
        <div
            v-if="!products.length"
            class="flex flex-col items-center justify-center rounded-2xl border border-dashed py-14 text-center text-sm opacity-75"
            :class="darkMode ? 'border-slate-700 text-slate-400' : 'border-slate-300 text-slate-500'"
        >
            <UtensilsCrossed class="mb-2 h-8 w-8 opacity-60" />
            <p>{{ t('pos.empty_products') }}</p>
        </div>

        <!-- Product Tiles -->
        <div v-else class="grid grid-cols-2 gap-3.5 sm:grid-cols-3 lg:grid-cols-3 xl:grid-cols-4">
            <button
                v-for="product in products"
                :key="product.uuid"
                type="button"
                :disabled="!product.is_available"
                class="group flex flex-col justify-between overflow-hidden rounded-3xl border p-3 text-start shadow-xs transition duration-150"
                :class="[
                    !product.is_available
                        ? 'cursor-not-allowed opacity-55'
                        : 'hover:-translate-y-0.5 hover:border-(--ros-primary) hover:shadow-md active:scale-[0.99]',
                    darkMode ? 'border-white/10 bg-slate-900/90 text-slate-100' : 'border-(--ros-border) bg-white text-slate-900',
                ]"
                @click="handleTileClick(product)"
            >
                <div>
                    <div
                        class="relative mb-2.5 flex h-28 w-full items-center justify-center overflow-hidden rounded-2xl"
                        :class="darkMode ? 'bg-slate-800' : 'bg-slate-100'"
                    >
                        <img
                            v-if="primaryImageUrl(product)"
                            :src="primaryImageUrl(product)!"
                            :alt="pickName(product.name)"
                            class="h-full w-full object-cover transition duration-300 group-hover:scale-105"
                            loading="lazy"
                        />
                        <UtensilsCrossed v-else class="h-7 w-7 opacity-40" />
                        <span
                            v-if="product.prep_time_minutes"
                            class="absolute bottom-1.5 end-1.5 rounded-lg bg-slate-950/75 px-1.5 py-0.5 font-mono text-[10px] font-bold text-white backdrop-blur-xs"
                        >
                            {{ product.prep_time_minutes }}m
                        </span>
                    </div>

                    <p class="line-clamp-2 text-sm font-bold leading-snug">{{ pickName(product.name) }}</p>
                    <p v-if="product.sku" class="mt-0.5 font-mono text-[11px] opacity-60">{{ product.sku }}</p>
                </div>

                <div class="mt-3 flex items-center justify-between gap-2">
                    <span class="font-mono text-sm font-extrabold tabular-nums text-(--ros-primary)">
                        {{ formatPosMinor(product.base_price_minor, currencyCode, currencyMinorUnit) }}
                    </span>

                    <span
                        v-if="!product.is_available"
                        class="rounded-lg bg-red-600/15 px-2 py-0.5 text-[10px] font-bold text-red-500"
                    >
                        {{ t('pos.unavailable_badge') }}
                    </span>
                    <span
                        v-else
                        class="inline-flex h-9 w-9 items-center justify-center rounded-xl bg-(--ros-primary)/15 text-(--ros-primary) transition group-hover:bg-(--ros-primary) group-hover:text-white"
                    >
                        <SlidersHorizontal v-if="(product.variations?.length ?? 0) > 0 || (product.extras?.length ?? 0) > 0" class="h-4 w-4" />
                        <Plus v-else class="h-4 w-4" />
                    </span>
                </div>
            </button>
        </div>

        <!-- Variation / Extras Customization Dialog -->
        <div
            v-if="customizingProduct"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 p-4"
            role="dialog"
            aria-modal="true"
        >
            <div
                class="w-full max-w-md rounded-2xl border p-5 shadow-2xl"
                :class="darkMode ? 'border-slate-800 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-900'"
            >
                <div class="flex items-center justify-between gap-3 border-b pb-3" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
                    <h3 class="text-base font-bold">{{ pickName(customizingProduct.name) }}</h3>
                    <button type="button" @click="customizingProduct = null">
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div v-if="customizingProduct.variations?.length" class="mt-4 space-y-2">
                    <p class="text-xs font-bold uppercase tracking-wide opacity-70">{{ t('public.variations') }}</p>
                    <div class="grid grid-cols-1 gap-2">
                        <label
                            v-for="v in customizingProduct.variations"
                            :key="v.id"
                            class="flex cursor-pointer items-center justify-between rounded-xl border px-3 py-2.5 text-sm font-semibold"
                            :class="
                                selectedVariationId === v.id
                                    ? 'border-(--ros-primary) bg-(--ros-primary)/10'
                                    : darkMode
                                      ? 'border-slate-800'
                                      : 'border-slate-200'
                            "
                        >
                            <div class="flex items-center gap-2">
                                <input v-model="selectedVariationId" type="radio" :value="v.id" />
                                <span>{{ pickName(v.name) }}</span>
                            </div>
                            <span class="font-mono text-xs">
                                {{
                                    formatPosMinor(
                                        v.pricing_mode === 'override' && v.price_minor !== null
                                            ? v.price_minor
                                            : customizingProduct.base_price_minor + (v.price_delta_minor ?? 0),
                                        currencyCode,
                                        currencyMinorUnit
                                    )
                                }}
                            </span>
                        </label>
                    </div>
                </div>

                <div v-if="customizingProduct.extras?.length" class="mt-4 space-y-2">
                    <p class="text-xs font-bold uppercase tracking-wide opacity-70">{{ t('public.extras') }}</p>
                    <div class="space-y-1.5">
                        <label
                            v-for="ex in customizingProduct.extras"
                            :key="ex.id"
                            class="flex cursor-pointer items-center justify-between rounded-xl border px-3 py-2 text-xs font-semibold"
                            :class="darkMode ? 'border-slate-800' : 'border-slate-200'"
                        >
                            <div class="flex items-center gap-2">
                                <input
                                    type="checkbox"
                                    :checked="Boolean(selectedExtras[ex.id])"
                                    @change="toggleExtra(ex.id)"
                                />
                                <span>{{ pickName(ex.name) }}</span>
                            </div>
                            <span class="font-mono">+ {{ formatPosMinor(ex.price_minor, currencyCode, currencyMinorUnit) }}</span>
                        </label>
                    </div>
                </div>

                <div class="mt-5 flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-xl border px-4 py-2 text-xs font-semibold"
                        :class="darkMode ? 'border-slate-700' : 'border-slate-300'"
                        @click="customizingProduct = null"
                    >
                        {{ t('pos.close_dialog') }}
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-(--ros-primary) px-4 py-2 text-xs font-bold text-white"
                        @click="confirmCustomizedAdd"
                    >
                        <Plus class="h-3.5 w-3.5" />
                        <span>{{ t('pos.quick_add') }}</span>
                    </button>
                </div>
            </div>
        </div>
    </div>
</template>
