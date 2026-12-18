<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Box, Plus, Search, Star, Trash2, Upload } from 'lucide-vue-next';
import Dish3DViewer from '@/components/menu/Dish3DViewer.vue';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { api } from '@/services/api';

const { t, locale } = useI18n();
const categories = ref<any[]>([]);
const products = ref<any[]>([]);
const selectedProduct = ref<any | null>(null);
const loading = ref(true);
const page = ref(1);
const lastPage = ref(1);
const search = ref('');
const filterCategoryId = ref('');
const confirmDeleteTarget = ref<{ type: 'product' | 'category'; item: any } | null>(null);
const message = ref<string | null>(null);
const error = ref<string | null>(null);
const uploading3d = ref(false);

const catForm = reactive({ en: '', fr: '', ar: '' });
const prodForm = reactive({
    category_id: '',
    en: '',
    fr: '',
    ar: '',
    base_price_minor: 100000,
    prep_time_minutes: 15,
});

const varForm = reactive({ en: '', price_minor: 0 });
const extraForm = reactive({ en: '', price_minor: 0 });

async function load(targetPage = 1): Promise<void> {
    loading.value = true;
    page.value = targetPage;
    try {
        const [catRes, prodRes] = await Promise.all([
            api.get('/restaurant/categories'),
            api.get('/restaurant/products', {
                params: {
                    page: page.value,
                    per_page: 20,
                    search: search.value || undefined,
                    category_id: filterCategoryId.value || undefined,
                },
            }),
        ]);
        categories.value = catRes.data.data;
        products.value = prodRes.data.data;
        lastPage.value = prodRes.data.last_page || 1;

        if (!prodForm.category_id && categories.value.length > 0) {
            prodForm.category_id = String(categories.value[0].id);
        }
        if (selectedProduct.value) {
            selectedProduct.value = products.value.find((p) => p.id === selectedProduct.value.id) ?? null;
        }
    } finally {
        loading.value = false;
    }
}

async function createCategory(): Promise<void> {
    error.value = null;
    try {
        await api.post('/restaurant/categories', {
            name: { en: catForm.en, fr: catForm.fr || catForm.en, ar: catForm.ar || catForm.en },
        });
        catForm.en = '';
        catForm.fr = '';
        catForm.ar = '';
        message.value = t('rest.catalog.cat_added');
        await load(page.value);
    } catch (err: any) {
        error.value = err?.response?.data?.message || t('rest.catalog.cat_error');
    }
}

async function createProduct(): Promise<void> {
    error.value = null;
    try {
        await api.post('/restaurant/products', {
            category_id: Number(prodForm.category_id),
            name: { en: prodForm.en, fr: prodForm.fr || prodForm.en, ar: prodForm.ar || prodForm.en },
            base_price_minor: Number(prodForm.base_price_minor),
            prep_time_minutes: Number(prodForm.prep_time_minutes),
        });
        prodForm.en = '';
        prodForm.fr = '';
        prodForm.ar = '';
        message.value = t('rest.catalog.prod_added');
        await load(page.value);
    } catch (err: any) {
        error.value = err?.response?.data?.message || t('rest.catalog.prod_error');
    }
}

async function toggleAvailability(prod: any): Promise<void> {
    await api.patch(`/restaurant/products/${prod.id}/availability`, { is_available: !prod.is_available });
    await load(page.value);
}

async function addVariation(): Promise<void> {
    if (!selectedProduct.value) return;
    await api.post(`/restaurant/products/${selectedProduct.value.id}/variations`, {
        name: { en: varForm.en },
        price_minor: Number(varForm.price_minor),
    });
    varForm.en = '';
    varForm.price_minor = 0;
    await load(page.value);
}

async function removeVariation(variationId: number): Promise<void> {
    if (!selectedProduct.value) return;
    await api.delete(`/restaurant/products/${selectedProduct.value.id}/variations/${variationId}`);
    await load(page.value);
}

async function addExtra(): Promise<void> {
    if (!selectedProduct.value) return;
    await api.post(`/restaurant/products/${selectedProduct.value.id}/extras`, {
        name: { en: extraForm.en },
        price_minor: Number(extraForm.price_minor),
    });
    extraForm.en = '';
    extraForm.price_minor = 0;
    await load(page.value);
}

async function removeExtra(extraId: number): Promise<void> {
    if (!selectedProduct.value) return;
    await api.delete(`/restaurant/products/${selectedProduct.value.id}/extras/${extraId}`);
    await load(page.value);
}

async function uploadProductImage(event: Event): Promise<void> {
    if (!selectedProduct.value) return;
    const file = (event.target as HTMLInputElement).files?.[0];
    if (!file) return;
    const fd = new FormData();
    fd.append('file', file);
    fd.append('is_primary', '1');
    await api.post(`/restaurant/products/${selectedProduct.value.id}/images`, fd, {
        headers: { 'Content-Type': 'multipart/form-data' },
    });
    await load(page.value);
}

async function setPrimaryImage(imageId: number): Promise<void> {
    if (!selectedProduct.value) return;
    await api.patch(`/restaurant/products/${selectedProduct.value.id}/images/${imageId}/primary`);
    await load(page.value);
}

async function removeImage(imageId: number): Promise<void> {
    if (!selectedProduct.value) return;
    await api.delete(`/restaurant/products/${selectedProduct.value.id}/images/${imageId}`);
    await load(page.value);
}

async function uploadProductModel3d(event: Event): Promise<void> {
    if (!selectedProduct.value) return;
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;
    uploading3d.value = true;
    error.value = null;
    try {
        const fd = new FormData();
        fd.append('file', file);
        fd.append('auto_rotate', '1');
        await api.post(`/restaurant/products/${selectedProduct.value.id}/model-3d`, fd, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        message.value = t('dish3d.glb_loaded');
        await load(page.value);
    } catch (err: any) {
        error.value = err?.response?.data?.message || t('common.failed');
    } finally {
        uploading3d.value = false;
        input.value = '';
    }
}

async function removeProductModel3d(): Promise<void> {
    if (!selectedProduct.value) return;
    await api.delete(`/restaurant/products/${selectedProduct.value.id}/model-3d`);
    await load(page.value);
}

async function executeDelete(): Promise<void> {
    if (!confirmDeleteTarget.value) return;
    const { type, item } = confirmDeleteTarget.value;
    if (type === 'product') {
        await api.delete(`/restaurant/products/${item.id}`);
        if (selectedProduct.value?.id === item.id) selectedProduct.value = null;
    } else {
        await api.delete(`/restaurant/categories/${item.id}`);
    }
    confirmDeleteTarget.value = null;
    await load(page.value);
}

onMounted(() => load(1));
</script>

<template>
    <RestaurantLayout v-slot="{ darkTheme }">
        <div class="flex flex-wrap items-center justify-between gap-4">
            <h2 class="text-xl font-bold">{{ t('rest.nav.catalog') }}</h2>
            <div class="flex flex-wrap items-center gap-2 text-xs">
                <div class="relative">
                    <Search class="pointer-events-none absolute top-2.5 start-3 h-4 w-4 text-(--ros-text-secondary)" />
                    <input
                        v-model="search"
                        type="text"
                        :placeholder="t('rest.catalog.search_placeholder')"
                        class="rounded-xl border py-2 ps-9 pe-3 focus:border-(--ros-primary) focus:outline-none"
                        :class="darkTheme ? 'border-slate-700 bg-slate-900 text-slate-100' : 'border-(--ros-border) bg-white'"
                        @keyup.enter="load(1)"
                    />
                </div>
                <select
                    v-model="filterCategoryId"
                    class="rounded-xl border px-3 py-2"
                    :class="darkTheme ? 'border-slate-700 bg-slate-900 text-slate-100' : 'border-(--ros-border) bg-white'"
                    @change="load(1)"
                >
                    <option value="">{{ t('rest.catalog.all_categories') }}</option>
                    <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name?.[locale] || c.name?.en }}</option>
                </select>
            </div>
        </div>

        <div v-if="message" class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2 text-xs text-emerald-800">{{ message }}</div>
        <div v-if="error" class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-2 text-xs text-red-800">{{ error }}</div>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <form class="rounded-3xl p-5 text-xs" :class="darkTheme ? 'border border-slate-800 bg-slate-900/90' : 'ros-glass'" @submit.prevent="createCategory">
                <h3 class="text-sm font-bold">{{ t('rest.catalog.new_category') }}</h3>
                <div class="mt-3 grid gap-2 sm:grid-cols-3">
                    <input v-model="catForm.en" type="text" required :placeholder="t('rest.catalog.name_en')" class="rounded-xl border border-(--ros-border) px-3 py-2" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    <input v-model="catForm.fr" type="text" :placeholder="t('rest.catalog.name_fr')" class="rounded-xl border border-(--ros-border) px-3 py-2" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    <input v-model="catForm.ar" type="text" :placeholder="t('rest.catalog.name_ar')" class="rounded-xl border border-(--ros-border) px-3 py-2" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                </div>
                <button type="submit" class="mt-3 inline-flex items-center gap-1.5 rounded-xl bg-(--ros-primary) px-4 py-2 font-semibold text-white">
                    <Plus class="h-3.5 w-3.5" />
                    <span>{{ t('rest.catalog.add_category') }}</span>
                </button>
            </form>

            <form class="rounded-3xl p-5 text-xs" :class="darkTheme ? 'border border-slate-800 bg-slate-900/90' : 'ros-glass'" @submit.prevent="createProduct">
                <h3 class="text-sm font-bold">{{ t('rest.catalog.new_product') }}</h3>
                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    <select v-model="prodForm.category_id" required class="rounded-xl border border-(--ros-border) px-3 py-2" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'">
                        <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name?.[locale] || c.name?.en }}</option>
                    </select>
                    <input v-model="prodForm.base_price_minor" type="number" required min="0" :placeholder="t('rest.catalog.price_minor')" class="rounded-xl border border-(--ros-border) px-3 py-2 tabular-nums" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    <input v-model="prodForm.en" type="text" required :placeholder="t('rest.catalog.product_name_en')" class="rounded-xl border border-(--ros-border) px-3 py-2" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    <input v-model="prodForm.ar" type="text" :placeholder="t('rest.catalog.product_name_ar')" class="rounded-xl border border-(--ros-border) px-3 py-2" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                </div>
                <button type="submit" class="mt-3 inline-flex items-center gap-1.5 rounded-xl bg-(--ros-primary) px-4 py-2 font-semibold text-white">
                    <Plus class="h-3.5 w-3.5" />
                    <span>{{ t('rest.catalog.add_product') }}</span>
                </button>
            </form>
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-3">
            <div class="overflow-x-auto rounded-3xl lg:col-span-2" :class="darkTheme ? 'border border-slate-800 bg-slate-900/90' : 'ros-glass'">
                <SkeletonLoader v-if="loading" variant="table" :count="6" :dark="darkTheme" />
                <div v-else-if="products.length === 0" class="p-8 text-center text-xs text-(--ros-text-secondary)">{{ t('rest.empty_state') }}</div>
                <table v-else class="min-w-full divide-y divide-(--ros-border) text-xs">
                    <thead>
                        <tr>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('rest.catalog.product_col') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('rest.catalog.price_minor') }}</th>
                            <th class="px-4 py-3 text-start font-semibold">{{ t('rest.catalog.availability_col') }}</th>
                            <th class="px-4 py-3 text-end font-semibold">{{ t('rest.catalog.actions_col') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-(--ros-border)">
                        <tr v-for="p in products" :key="p.id">
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <button type="button" class="text-start font-semibold text-(--ros-primary) hover:underline" @click="selectedProduct = p">
                                        {{ p.name?.[locale] || p.name?.en }}
                                    </button>
                                    <span v-if="p.model_3d_path" class="inline-flex items-center gap-1 rounded-full bg-teal-500/15 px-2 py-0.5 text-[10px] font-bold text-teal-600">
                                        <Box class="h-3 w-3" /> {{ t('dish3d.badge_3d') }}
                                    </span>
                                </div>
                                <p class="text-[11px] text-(--ros-text-secondary)">{{ p.category?.name?.[locale] || p.category?.name?.en }}</p>
                            </td>
                            <td class="px-4 py-3 font-mono tabular-nums">{{ p.base_price_minor }}</td>
                            <td class="px-4 py-3">
                                <button
                                    type="button"
                                    class="rounded-full px-2.5 py-0.5 font-mono text-[11px] font-semibold"
                                    :class="p.is_available ? 'bg-emerald-50 text-(--ros-success)' : 'bg-red-50 text-(--ros-danger)'"
                                    @click="toggleAvailability(p)"
                                >
                                    {{ p.is_available ? t('common.available') : t('common.unavailable') }}
                                </button>
                            </td>
                            <td class="px-4 py-3 text-end">
                                <button
                                    type="button"
                                    :aria-label="t('rest.catalog.delete_product_aria')"
                                    class="rounded-lg p-1 text-(--ros-danger) hover:bg-red-50"
                                    @click="confirmDeleteTarget = { type: 'product', item: p }"
                                >
                                    <Trash2 class="h-4 w-4" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>

                <div v-if="lastPage > 1" class="flex items-center justify-end gap-2 border-t border-(--ros-border) px-4 py-3 text-xs">
                    <button type="button" :disabled="page <= 1" class="rounded-lg border border-(--ros-border) px-3 py-1 disabled:opacity-50" @click="load(page - 1)">{{ t('common.prev') }}</button>
                    <span class="font-mono tabular-nums">{{ page }} / {{ lastPage }}</span>
                    <button type="button" :disabled="page >= lastPage" class="rounded-lg border border-(--ros-border) px-3 py-1 disabled:opacity-50" @click="load(page + 1)">{{ t('common.next') }}</button>
                </div>
            </div>

            <div v-if="selectedProduct" class="space-y-4 rounded-3xl p-5 text-xs" :class="darkTheme ? 'border border-slate-800 bg-slate-900/90' : 'ros-glass'">
                <h3 class="text-sm font-bold">{{ selectedProduct.name?.[locale] || selectedProduct.name?.en }} — {{ t('rest.catalog.options_label') }}</h3>
                <div>
                    <p class="font-semibold">{{ t('rest.catalog.images_count', { count: selectedProduct.images?.length || 0 }) }}</p>
                    <div class="mt-2 space-y-1.5">
                        <div v-for="img in selectedProduct.images" :key="img.id" class="flex items-center justify-between rounded-lg border border-(--ros-border) px-2.5 py-1.5">
                            <span class="truncate font-mono text-[11px]">{{ img.is_primary ? t('rest.catalog.primary_badge') : t('rest.catalog.gallery_badge') }}</span>
                            <div class="flex items-center gap-1.5">
                                <button v-if="!img.is_primary" type="button" :aria-label="t('rest.catalog.primary_badge')" class="text-(--ros-warning)" @click="setPrimaryImage(img.id)"><Star class="h-3.5 w-3.5" /></button>
                                <button type="button" :aria-label="t('common.delete')" class="text-(--ros-danger)" @click="removeImage(img.id)"><Trash2 class="h-3.5 w-3.5" /></button>
                            </div>
                        </div>
                    </div>
                    <label class="mt-2 inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-(--ros-border) px-3 py-1.5 font-semibold">
                        <Upload class="h-3.5 w-3.5 text-(--ros-primary)" />
                        <span>{{ t('rest.catalog.upload_photo') }}</span>
                        <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="uploadProductImage" />
                    </label>
                </div>
                <div class="border-t border-(--ros-border) pt-3">
                    <div class="flex items-center justify-between gap-2">
                        <p class="inline-flex items-center gap-1.5 font-semibold">
                            <Box class="h-3.5 w-3.5 text-(--ros-primary)" />
                            <span>{{ t('dish3d.catalog_section') }}</span>
                        </p>
                        <button
                            v-if="selectedProduct.model_3d_path"
                            type="button"
                            class="inline-flex items-center gap-1 text-[11px] font-semibold text-(--ros-danger) hover:underline"
                            @click="removeProductModel3d"
                        >
                            <Trash2 class="h-3 w-3" /> {{ t('dish3d.remove_3d') }}
                        </button>
                    </div>
                    <div v-if="selectedProduct.model_3d_path" class="mt-2">
                        <Dish3DViewer
                            height-class="h-52"
                            :model-url="selectedProduct.model_3d_path"
                            :poster-url="selectedProduct.images?.[0]?.path"
                            :title="selectedProduct.name?.[locale] || selectedProduct.name?.en || ''"
                            :auto-rotate="selectedProduct.model_3d_config?.auto_rotate ?? true"
                        />
                    </div>
                    <p v-else class="mt-1.5 text-[11px] text-(--ros-text-secondary)">
                        {{ t('dish3d.no_3d_uploaded') }}
                    </p>
                    <label class="mt-2 inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-(--ros-border) px-3 py-1.5 font-semibold">
                        <Upload class="h-3.5 w-3.5 text-(--ros-primary)" />
                        <span>{{ uploading3d ? t('dish3d.uploading_3d') : t('dish3d.upload_3d') }}</span>
                        <input type="file" accept=".glb,.gltf,model/gltf-binary,model/gltf+json" class="hidden" :disabled="uploading3d" @change="uploadProductModel3d" />
                    </label>
                </div>
                <div class="border-t border-(--ros-border) pt-3">
                    <p class="font-semibold">{{ t('rest.catalog.variations') }}</p>
                    <ul class="mt-1 space-y-1">
                        <li v-for="v in selectedProduct.variations" :key="v.id" class="flex items-center justify-between font-mono tabular-nums">
                            <span>{{ v.name?.[locale] || v.name?.en }} ({{ v.price_minor }})</span>
                            <button type="button" :aria-label="t('common.delete')" class="text-(--ros-danger)" @click="removeVariation(v.id)"><Trash2 class="h-3.5 w-3.5" /></button>
                        </li>
                    </ul>
                    <div class="mt-2 flex gap-1.5">
                        <input v-model="varForm.en" type="text" :placeholder="t('rest.catalog.size_placeholder')" class="w-full rounded-lg border border-(--ros-border) px-2 py-1" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                        <input v-model="varForm.price_minor" type="number" :placeholder="t('common.price')" class="w-24 rounded-lg border border-(--ros-border) px-2 py-1" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                        <button type="button" class="rounded-lg bg-(--ros-primary) px-2.5 py-1 font-semibold text-white" @click="addVariation">{{ t('common.add') }}</button>
                    </div>
                </div>
                <div class="border-t border-(--ros-border) pt-3">
                    <p class="font-semibold">{{ t('rest.catalog.extras') }}</p>
                    <ul class="mt-1 space-y-1">
                        <li v-for="ex in selectedProduct.extras" :key="ex.id" class="flex items-center justify-between font-mono tabular-nums">
                            <span>{{ ex.name?.[locale] || ex.name?.en }} (+{{ ex.price_minor }})</span>
                            <button type="button" :aria-label="t('common.delete')" class="text-(--ros-danger)" @click="removeExtra(ex.id)"><Trash2 class="h-3.5 w-3.5" /></button>
                        </li>
                    </ul>
                    <div class="mt-2 flex gap-1.5">
                        <input v-model="extraForm.en" type="text" :placeholder="t('rest.catalog.addon_placeholder')" class="w-full rounded-lg border border-(--ros-border) px-2 py-1" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                        <input v-model="extraForm.price_minor" type="number" :placeholder="t('common.price')" class="w-24 rounded-lg border border-(--ros-border) px-2 py-1" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                        <button type="button" class="rounded-lg bg-(--ros-primary) px-2.5 py-1 font-semibold text-white" @click="addExtra">{{ t('common.add') }}</button>
                    </div>
                </div>
            </div>
        </div>

        <div v-if="confirmDeleteTarget" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs">
            <div class="w-full max-w-sm rounded-3xl border p-6 text-xs" :class="darkTheme ? 'border-slate-700 bg-slate-900 text-slate-100' : 'border-(--ros-border) bg-white text-(--ros-text-primary)'">
                <h3 class="text-sm font-bold">{{ t('rest.confirm_delete') }}</h3>
                <p class="mt-2 text-(--ros-text-secondary)">{{ t('rest.catalog.delete_item_prompt', { name: confirmDeleteTarget.item.name?.[locale] || confirmDeleteTarget.item.name?.en || '' }) }}</p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="rounded-xl border border-(--ros-border) px-4 py-2 font-semibold" @click="confirmDeleteTarget = null">{{ t('common.cancel') }}</button>
                    <button type="button" class="rounded-xl bg-(--ros-danger) px-4 py-2 font-semibold text-white" @click="executeDelete">{{ t('common.delete') }}</button>
                </div>
            </div>
        </div>
    </RestaurantLayout>
</template>
