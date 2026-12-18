<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { Upload } from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import { api } from '@/services/api';

const { t } = useI18n();
const feedback = ref<string | null>(null);
const error = ref<string | null>(null);

const form = reactive({
    name: '',
    legal_name: '',
    email: '',
    phone: '',
    address_line: '',
    city: '',
    commercial_register_number: '',
    tax_id_number: '',
    currency_code: 'DZD',
    default_locale: 'en',
    logo_path: '' as string | null,
    cover_path: '' as string | null,
});

async function load(): Promise<void> {
    const { data } = await api.get('/restaurant/profile');
    Object.assign(form, data.data);
}

async function saveProfile(): Promise<void> {
    feedback.value = null;
    error.value = null;
    try {
        await api.patch('/restaurant/profile', {
            name: form.name,
            legal_name: form.legal_name,
            email: form.email,
            phone: form.phone,
            address_line: form.address_line,
            city: form.city,
            commercial_register_number: form.commercial_register_number,
            tax_id_number: form.tax_id_number,
            currency_code: form.currency_code,
            default_locale: form.default_locale,
        });
        feedback.value = 'Restaurant profile saved.';
    } catch (err: any) {
        error.value = err?.response?.data?.message || 'Unable to update profile.';
    }
}

async function uploadMedia(type: 'logo' | 'cover', event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;

    const payload = new FormData();
    payload.append('type', type);
    payload.append('file', file);

    try {
        const { data } = await api.post('/restaurant/profile/media', payload, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        form.logo_path = data.data.logo_path;
        form.cover_path = data.data.cover_path;
        feedback.value = `${type} uploaded.`;
    } catch (err: any) {
        error.value = err?.response?.data?.message || 'Image upload failed.';
    }
}

onMounted(load);
</script>

<template>
    <RestaurantLayout v-slot="{ darkTheme }">
        <h2 class="text-xl font-bold">{{ t('rest.nav.profile') }}</h2>
        <div v-if="feedback" class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs text-emerald-800">{{ feedback }}</div>
        <div v-if="error" class="mt-4 rounded-xl border border-red-200 bg-red-50 px-4 py-2.5 text-xs text-red-800">{{ error }}</div>

        <div class="mt-6 grid gap-6 lg:grid-cols-3">
            <form class="grid gap-4 rounded-2xl border p-6 sm:grid-cols-2 lg:col-span-2" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'" @submit.prevent="saveProfile">
                <div>
                    <label class="block text-xs font-semibold">Restaurant Name</label>
                    <input v-model="form.name" type="text" required class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" />
                </div>
                <div>
                    <label class="block text-xs font-semibold">Legal / Registered Name</label>
                    <input v-model="form.legal_name" type="text" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" />
                </div>
                <div>
                    <label class="block text-xs font-semibold">Contact Email</label>
                    <input v-model="form.email" type="email" required class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" />
                </div>
                <div>
                    <label class="block text-xs font-semibold">Phone</label>
                    <input v-model="form.phone" type="text" required class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" />
                </div>
                <div>
                    <label class="block text-xs font-semibold">Address</label>
                    <input v-model="form.address_line" type="text" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" />
                </div>
                <div>
                    <label class="block text-xs font-semibold">City</label>
                    <input v-model="form.city" type="text" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" />
                </div>
                <div>
                    <label class="block text-xs font-semibold">Commercial Register (RC)</label>
                    <input v-model="form.commercial_register_number" type="text" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" />
                </div>
                <div>
                    <label class="block text-xs font-semibold">Tax ID (NIF)</label>
                    <input v-model="form.tax_id_number" type="text" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" />
                </div>
                <div>
                    <label class="block text-xs font-semibold">Currency (ISO)</label>
                    <input v-model="form.currency_code" type="text" maxlength="3" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs uppercase" />
                </div>
                <div>
                    <label class="block text-xs font-semibold">Default Language</label>
                    <select v-model="form.default_locale" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs">
                        <option value="en">English</option>
                        <option value="fr">Francais</option>
                        <option value="ar">Arabic</option>
                    </select>
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="rounded-xl bg-(--ros-primary) px-5 py-2.5 text-xs font-semibold text-white">
                        {{ t('dev.actions.save') }}
                    </button>
                </div>
            </form>

            <div class="space-y-4 rounded-2xl border p-6 text-xs" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'">
                <h3 class="text-sm font-bold">Logo & Cover Media</h3>
                <div>
                    <p class="font-semibold">Logo</p>
                    <img v-if="form.logo_path" :src="`/storage/${form.logo_path}`" alt="Logo" class="mt-2 h-20 w-20 rounded-xl border border-(--ros-border) object-cover" />
                    <label class="mt-2 inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-(--ros-border) px-3 py-2 font-semibold">
                        <Upload class="h-3.5 w-3.5 text-(--ros-primary)" />
                        <span>Upload Logo (PNG/JPG/WebP)</span>
                        <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="uploadMedia('logo', $event)" />
                    </label>
                </div>
                <div>
                    <p class="font-semibold">Cover Banner</p>
                    <img v-if="form.cover_path" :src="`/storage/${form.cover_path}`" alt="Cover" class="mt-2 h-24 w-full rounded-xl border border-(--ros-border) object-cover" />
                    <label class="mt-2 inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-(--ros-border) px-3 py-2 font-semibold">
                        <Upload class="h-3.5 w-3.5 text-(--ros-primary)" />
                        <span>Upload Cover</span>
                        <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="uploadMedia('cover', $event)" />
                    </label>
                </div>
            </div>
        </div>
    </RestaurantLayout>
</template>
