<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Plus, Trash2, Upload } from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import { api } from '@/services/api';

const { t, locale } = useI18n();
const categories = ref<any[]>([]);
const products = ref<any[]>([]);
const selectedProduct = ref<any | null>(null);
const message = ref<string | null>(null);
const error = ref<string | null>(null);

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

async function load(): Promise<void> {
    const [catRes, prodRes] = await Promise.all([
        api.get('/restaurant/categories'),
        api.get('/restaurant/products'),
    ]);
    categories.value = catRes.data.data;
    products.value = prodRes.data.data;
    if (!prodForm.category_id && categories.value.length > 0) {
        prodForm.category_id = String(categories.value[0].id);
    }
    if (selectedProduct.value) {
        selectedProduct.value = products.value.find((p) => p.id === selectedProduct.value.id) ?? null;
    }
}

async function createCategory(): Promise<void> {
    error.value = null;
    await api.post('/restaurant/categories', {
        name: { en: catForm.en, fr: catForm.fr || catForm.en, ar: catForm.ar || catForm.en },
    });
    catForm.en = '';
    catForm.fr = '';
    catForm.ar = '';
    message.value = 'Category added.';
    await load();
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
        message.value = 'Product added.';
        await load();
    } catch (err: any) {
        error.value = err?.response?.data?.message || 'Unable to create product.';
    }
}

async function toggleAvailability(prod: any): Promise<void> {
    await api.patch(`/restaurant/products/${prod.id}/availability`, { is_available: !prod.is_available });
    await load();
}

async function addVariation(): Promise<void> {
    if (!selectedProduct.value) return;
    await api.post(`/restaurant/products/${selectedProduct.value.id}/variations`, {
        name: { en: varForm.en },
        price_minor: Number(varForm.price_minor),
    });
    varForm.en = '';
    varForm.price_minor = 0;
    await load();
}

async function addExtra(): Promise<void> {
    if (!selectedProduct.value) return;
    await api.post(`/restaurant/products/${selectedProduct.value.id}/extras`, {
        name: { en: extraForm.en },
        price_minor: Number(extraForm.price_minor),
    });
    extraForm.en = '';
    extraForm.price_minor = 0;
    await load();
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
    await load();
}

async function removeProduct(id: number): Promise<void> {
    await api.delete(`/restaurant/products/${id}`);
    if (selectedProduct.value?.id === id) selectedProduct.value = null;
    await load();
}

onMounted(load);
</script>

<template>
    <RestaurantLayout v-slot="{ darkTheme }">
        <h2 class="text-xl font-bold">{{ t('rest.nav.catalog') }}</h2>
        <div v-if="message" class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2 text-xs text-emerald-800">{{ message }}</div>
        <div v-if="error" class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-2 text-xs text-red-800">{{ error }}</div>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <form class="rounded-2xl border p-5 text-xs" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'" @submit.prevent="createCategory">
                <h3 class="text-sm font-bold">New Category</h3>
                <div class="mt-3 grid gap-2 sm:grid-cols-3">
                    <input v-model="catForm.en" type="text" required placeholder="Name (EN)" class="rounded-xl border border-(--ros-border) px-3 py-2" />
                    <input v-model="catForm.fr" type="text" placeholder="Name (FR)" class="rounded-xl border border-(--ros-border) px-3 py-2" />
                    <input v-model="catForm.ar" type="text" placeholder="الاسم (AR)" class="rounded-xl border border-(--ros-border) px-3 py-2" />
                </div>
                <button type="submit" class="mt-3 inline-flex items-center gap-1.5 rounded-xl bg-(--ros-primary) px-4 py-2 font-semibold text-white">
                    <Plus class="h-3.5 w-3.5" />
                    <span>Add Category</span>
                </button>
            </form>

            <form class="rounded-2xl border p-5 text-xs" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'" @submit.prevent="createProduct">
                <h3 class="text-sm font-bold">New Product</h3>
                <div class="mt-3 grid gap-2 sm:grid-cols-2">
                    <select v-model="prodForm.category_id" required class="rounded-xl border border-(--ros-border) px-3 py-2">
                        <option v-for="c in categories" :key="c.id" :value="c.id">{{ c.name?.[locale] || c.name?.en }}</option>
                    </select>
                    <input v-model="prodForm.base_price_minor" type="number" required min="0" placeholder="Price (minor units)" class="rounded-xl border border-(--ros-border) px-3 py-2" />
                    <input v-model="prodForm.en" type="text" required placeholder="Product Name (EN)" class="rounded-xl border border-(--ros-border) px-3 py-2" />
                    <input v-model="prodForm.ar" type="text" placeholder="اسم الطبق (AR)" class="rounded-xl border border-(--ros-border) px-3 py-2" />
                </div>
                <button type="submit" class="mt-3 inline-flex items-center gap-1.5 rounded-xl bg-(--ros-primary) px-4 py-2 font-semibold text-white">
                    <Plus class="h-3.5 w-3.5" />
                    <span>Add Product</span>
                </button>
            </form>
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-3">
            <div class="overflow-x-auto rounded-2xl border lg:col-span-2" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                <table class="min-w-full divide-y divide-(--ros-border) text-xs">
                    <thead>
                        <tr>
                            <th class="px-4 py-3 text-start font-semibold">Product</th>
                            <th class="px-4 py-3 text-start font-semibold">Price (minor)</th>
                            <th class="px-4 py-3 text-start font-semibold">Availability</th>
                            <th class="px-4 py-3 text-end font-semibold">Actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-(--ros-border)">
                        <tr v-for="p in products" :key="p.id">
                            <td class="px-4 py-3">
                                <button type="button" class="text-start font-semibold text-(--ros-primary) hover:underline" @click="selectedProduct = p">
                                    {{ p.name?.[locale] || p.name?.en }}
                                </button>
                                <p class="text-[11px] text-(--ros-text-secondary)">{{ p.category?.name?.en }}</p>
                            </td>
                            <td class="px-4 py-3 font-mono">{{ p.base_price_minor }}</td>
                            <td class="px-4 py-3">
                                <button
                                    type="button"
                                    class="rounded-full px-2.5 py-0.5 font-mono text-[11px] font-semibold"
                                    :class="p.is_available ? 'bg-emerald-50 text-(--ros-success)' : 'bg-red-50 text-(--ros-danger)'"
                                    @click="toggleAvailability(p)"
                                >
                                    {{ p.is_available ? 'available' : 'unavailable' }}
                                </button>
                            </td>
                            <td class="px-4 py-3 text-end">
                                <button type="button" class="rounded-lg p-1 text-(--ros-danger) hover:bg-red-50" @click="removeProduct(p.id)">
                                    <Trash2 class="h-4 w-4" />
                                </button>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div v-if="selectedProduct" class="space-y-4 rounded-2xl border p-5 text-xs" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                <h3 class="text-sm font-bold">{{ selectedProduct.name?.en }} — Options</h3>
                <div>
                    <p class="font-semibold">Images ({{ selectedProduct.images?.length || 0 }})</p>
                    <label class="mt-2 inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-(--ros-border) px-3 py-1.5 font-semibold">
                        <Upload class="h-3.5 w-3.5 text-(--ros-primary)" />
                        <span>Upload Photo</span>
                        <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="uploadProductImage" />
                    </label>
                </div>
                <div class="border-t border-(--ros-border) pt-3">
                    <p class="font-semibold">Variations</p>
                    <ul class="mt-1 space-y-1">
                        <li v-for="v in selectedProduct.variations" :key="v.id" class="flex justify-between font-mono">
                            <span>{{ v.name?.en }}</span>
                            <span>{{ v.price_minor }}</span>
                        </li>
                    </ul>
                    <div class="mt-2 flex gap-1.5">
                        <input v-model="varForm.en" type="text" placeholder="Size" class="w-full rounded-lg border border-(--ros-border) px-2 py-1" />
                        <input v-model="varForm.price_minor" type="number" placeholder="Price" class="w-24 rounded-lg border border-(--ros-border) px-2 py-1" />
                        <button type="button" class="rounded-lg bg-(--ros-primary) px-2.5 py-1 font-semibold text-white" @click="addVariation">Add</button>
                    </div>
                </div>
                <div class="border-t border-(--ros-border) pt-3">
                    <p class="font-semibold">Extras</p>
                    <ul class="mt-1 space-y-1">
                        <li v-for="ex in selectedProduct.extras" :key="ex.id" class="flex justify-between font-mono">
                            <span>{{ ex.name?.en }}</span>
                            <span>+{{ ex.price_minor }}</span>
                        </li>
                    </ul>
                    <div class="mt-2 flex gap-1.5">
                        <input v-model="extraForm.en" type="text" placeholder="Add-on" class="w-full rounded-lg border border-(--ros-border) px-2 py-1" />
                        <input v-model="extraForm.price_minor" type="number" placeholder="Price" class="w-24 rounded-lg border border-(--ros-border) px-2 py-1" />
                        <button type="button" class="rounded-lg bg-(--ros-primary) px-2.5 py-1 font-semibold text-white" @click="addExtra">Add</button>
                    </div>
                </div>
            </div>
        </div>
    </RestaurantLayout>
</template>
