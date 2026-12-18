<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { AlertCircle, CheckCircle2, Clock, ExternalLink, Globe, Instagram, MapPin, Phone, Share2, Upload } from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { api } from '@/services/api';
import { useAuthStore } from '@/stores/auth';

const { t } = useI18n();
const auth = useAuthStore();
const loading = ref(true);
const saving = ref(false);
const feedback = ref<string | null>(null);
const error = ref<string | null>(null);

const weekdays = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as const;

type DaySchedule = { open: string; close: string; closed: boolean };

function defaultHours(): Record<string, DaySchedule> {
    const map: Record<string, DaySchedule> = {};
    for (const day of weekdays) {
        map[day] = { open: '11:00', close: '23:00', closed: false };
    }
    return map;
}

const form = reactive({
    name: '',
    slug: '',
    legal_name: '',
    email: '',
    phone: '',
    secondary_phone: '',
    website: '',
    address_line: '',
    city: '',
    commercial_register_number: '',
    tax_id_number: '',
    currency_code: 'DZD',
    default_locale: 'en',
    logo_path: '' as string | null,
    cover_path: '' as string | null,
    translations: {
        en: { name: '', description: '' },
        fr: { name: '', description: '' },
        ar: { name: '', description: '' },
    } as Record<string, { name: string; description: string }>,
    opening_hours: defaultHours(),
    metadata: {
        cuisine_type: '',
        instagram_url: '',
        facebook_url: '',
        maps_url: '',
    },
});

function resolveMediaUrl(path: string | null | undefined): string {
    if (!path) return '';
    if (path.startsWith('http://') || path.startsWith('https://') || path.startsWith('/')) return path;
    return `/storage/${path}`;
}

async function load(): Promise<void> {
    loading.value = true;
    try {
        const { data } = await api.get('/restaurant/profile');
        const profile = data.data;
        Object.assign(form, {
            ...profile,
            secondary_phone: profile.secondary_phone || '',
            website: profile.website || '',
            translations: {
                en: { name: profile.translations?.en?.name || '', description: profile.translations?.en?.description || '' },
                fr: { name: profile.translations?.fr?.name || '', description: profile.translations?.fr?.description || '' },
                ar: { name: profile.translations?.ar?.name || '', description: profile.translations?.ar?.description || '' },
            },
            opening_hours: { ...defaultHours(), ...(profile.opening_hours || {}) },
            metadata: {
                cuisine_type: profile.metadata?.cuisine_type || '',
                instagram_url: profile.metadata?.instagram_url || '',
                facebook_url: profile.metadata?.facebook_url || '',
                maps_url: profile.metadata?.maps_url || '',
            },
        });
    } finally {
        loading.value = false;
    }
}

async function saveProfile(): Promise<void> {
    feedback.value = null;
    error.value = null;
    saving.value = true;
    try {
        await api.patch('/restaurant/profile', {
            name: form.name,
            legal_name: form.legal_name,
            email: form.email,
            phone: form.phone,
            secondary_phone: form.secondary_phone || null,
            website: form.website || null,
            address_line: form.address_line,
            city: form.city,
            commercial_register_number: form.commercial_register_number,
            tax_id_number: form.tax_id_number,
            currency_code: form.currency_code,
            default_locale: form.default_locale,
            translations: form.translations,
            opening_hours: form.opening_hours,
            metadata: {
                cuisine_type: form.metadata.cuisine_type || null,
                instagram_url: form.metadata.instagram_url || null,
                facebook_url: form.metadata.facebook_url || null,
                maps_url: form.metadata.maps_url || null,
            },
        });
        feedback.value = t('rest.profile.saved_msg');
        await auth.fetchTenantContext().catch(() => {});
    } catch (err: any) {
        error.value = err?.response?.data?.message || t('rest.profile.save_error');
    } finally {
        saving.value = false;
    }
}

async function uploadMedia(type: 'logo' | 'cover', event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;
    error.value = null;

    const payload = new FormData();
    payload.append('type', type);
    payload.append('file', file);

    try {
        const { data } = await api.post('/restaurant/profile/media', payload, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        form.logo_path = data.data.logo_path;
        form.cover_path = data.data.cover_path;
        feedback.value = t('rest.profile.uploaded_msg');
    } catch (err: any) {
        error.value = err?.response?.data?.message || t('rest.profile.upload_error');
    }
}

onMounted(load);
</script>

<template>
    <RestaurantLayout v-slot="{ darkTheme }">
        <h2 class="text-xl font-bold">{{ t('rest.nav.profile') }}</h2>
        <div v-if="feedback" class="mt-4 flex items-center gap-2 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2.5 text-xs text-emerald-800">
            <CheckCircle2 class="h-4 w-4 shrink-0 text-(--ros-success)" />
            <span>{{ feedback }}</span>
        </div>
        <div v-if="error" class="mt-4 flex items-center gap-2 rounded-xl border border-red-200 bg-red-50 px-4 py-2.5 text-xs text-red-800">
            <AlertCircle class="h-4 w-4 shrink-0 text-(--ros-danger)" />
            <span>{{ error }}</span>
        </div>

        <SkeletonLoader v-if="loading" variant="detail" class="mt-6" :dark="darkTheme" />

        <div v-else class="mt-6 grid gap-6 lg:grid-cols-3">
            <form class="space-y-6 rounded-3xl p-6 lg:col-span-2" :class="darkTheme ? 'border border-slate-800 bg-slate-900/90' : 'ros-glass'" @submit.prevent="saveProfile">
                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="block text-xs font-semibold">{{ t('rest.profile.restaurant_name') }}</label>
                        <input v-model="form.name" type="text" required class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold">{{ t('rest.profile.legal_name') }}</label>
                        <input v-model="form.legal_name" type="text" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold">{{ t('rest.profile.contact_email') }}</label>
                        <input v-model="form.email" type="email" required class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold">{{ t('rest.profile.phone') }}</label>
                        <input v-model="form.phone" type="text" required class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold">{{ t('rest.profile.secondary_phone') }}</label>
                        <input v-model="form.secondary_phone" type="text" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold">{{ t('rest.profile.website_url') }}</label>
                        <input v-model="form.website" type="url" placeholder="https://..." class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold">{{ t('rest.profile.cuisine_type') }}</label>
                        <input v-model="form.metadata.cuisine_type" type="text" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold">{{ t('rest.profile.instagram_url') }}</label>
                        <input v-model="form.metadata.instagram_url" type="url" placeholder="https://instagram.com/..." class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold">{{ t('rest.profile.facebook_url') }}</label>
                        <input v-model="form.metadata.facebook_url" type="url" placeholder="https://facebook.com/..." class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold">{{ t('rest.profile.maps_url') }}</label>
                        <input v-model="form.metadata.maps_url" type="url" placeholder="https://maps.google.com/..." class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold">{{ t('rest.profile.address') }}</label>
                        <input v-model="form.address_line" type="text" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold">{{ t('rest.profile.city') }}</label>
                        <input v-model="form.city" type="text" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold">{{ t('rest.profile.commercial_register') }}</label>
                        <input v-model="form.commercial_register_number" type="text" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold">{{ t('rest.profile.tax_id') }}</label>
                        <input v-model="form.tax_id_number" type="text" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold">{{ t('rest.profile.currency_iso') }}</label>
                        <input v-model="form.currency_code" type="text" maxlength="3" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs uppercase" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                    </div>
                    <div>
                        <label class="block text-xs font-semibold">{{ t('rest.profile.default_lang') }}</label>
                        <select v-model="form.default_locale" class="mt-1.5 w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'">
                            <option value="en">{{ t('rest.profile.lang_en') }}</option>
                            <option value="fr">{{ t('rest.profile.lang_fr') }}</option>
                            <option value="ar">{{ t('rest.profile.lang_ar') }}</option>
                        </select>
                    </div>
                </div>

                <div class="border-t border-(--ros-border) pt-5">
                    <h3 class="text-xs font-bold uppercase text-(--ros-text-secondary)">{{ t('rest.profile.brand_descriptions') }}</h3>
                    <div class="mt-3 grid gap-3 sm:grid-cols-3 text-xs">
                        <div v-for="loc in ['en', 'fr', 'ar']" :key="loc" class="space-y-2 rounded-xl border border-(--ros-border) p-3">
                            <span class="font-mono font-bold uppercase text-(--ros-primary)">{{ loc }}</span>
                            <input v-model="form.translations[loc].name" type="text" :placeholder="t('rest.profile.name_loc', { loc })" class="w-full rounded-lg border border-(--ros-border) px-2.5 py-1.5" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                            <input v-model="form.translations[loc].description" type="text" :placeholder="t('rest.profile.tagline_loc', { loc })" class="w-full rounded-lg border border-(--ros-border) px-2.5 py-1.5" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                        </div>
                    </div>
                </div>

                <div class="border-t border-(--ros-border) pt-5">
                    <div class="flex items-center gap-2">
                        <Clock class="h-4 w-4 text-(--ros-primary)" />
                        <h3 class="text-xs font-bold uppercase text-(--ros-text-secondary)">{{ t('rest.opening_hours') }}</h3>
                    </div>
                    <div class="mt-3 space-y-2 text-xs">
                        <div v-for="day in weekdays" :key="day" class="flex flex-wrap items-center justify-between gap-2 rounded-xl border border-(--ros-border) px-3 py-2">
                            <span class="w-24 font-semibold">{{ t(`rest.profile.days.${day}`) }}</span>
                            <label class="inline-flex items-center gap-1.5">
                                <input v-model="form.opening_hours[day].closed" type="checkbox" />
                                <span>{{ t('rest.profile.closed') }}</span>
                            </label>
                            <div v-if="!form.opening_hours[day].closed" class="flex items-center gap-2">
                                <input v-model="form.opening_hours[day].open" type="time" class="rounded-lg border border-(--ros-border) px-2 py-1" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                                <span>-</span>
                                <input v-model="form.opening_hours[day].close" type="time" class="rounded-lg border border-(--ros-border) px-2 py-1" :class="darkTheme ? 'bg-slate-950 text-slate-100 border-slate-700' : 'bg-white'" />
                            </div>
                        </div>
                    </div>
                </div>

                <button type="submit" :disabled="saving" class="rounded-xl bg-(--ros-primary) px-5 py-2.5 text-xs font-semibold text-white disabled:opacity-60">
                    {{ saving ? t('auth.loading') : t('dev.actions.save') }}
                </button>
            </form>

            <div class="space-y-5">
                <!-- Live Public Restaurant Card Preview -->
                <div class="overflow-hidden rounded-3xl text-xs" :class="darkTheme ? 'border border-slate-800 bg-slate-900/90' : 'ros-glass'">
                    <div class="relative h-28 bg-slate-900">
                        <img
                            v-if="form.cover_path"
                            :src="resolveMediaUrl(form.cover_path)"
                            :alt="form.name"
                            class="h-full w-full object-cover opacity-80"
                        />
                        <div class="absolute inset-0 bg-gradient-to-t from-slate-950/90 via-slate-950/35 to-transparent" />
                        <span class="absolute bottom-3 start-4 font-bold text-white">{{ t('rest.profile.public_preview_title') }}</span>
                    </div>
                    <div class="space-y-3 p-5">
                        <div class="flex items-center gap-3">
                            <img
                                v-if="form.logo_path"
                                :src="resolveMediaUrl(form.logo_path)"
                                :alt="form.name"
                                class="h-12 w-12 rounded-2xl border border-white/20 object-cover"
                            />
                            <div class="min-w-0">
                                <p class="truncate text-sm font-extrabold">{{ form.name }}</p>
                                <p v-if="form.metadata.cuisine_type" class="truncate text-[11px] font-semibold text-(--ros-primary)">
                                    {{ form.metadata.cuisine_type }}
                                </p>
                            </div>
                        </div>

                        <div class="space-y-1.5 text-[11px] text-(--ros-text-secondary)">
                            <p v-if="form.address_line || form.city" class="flex items-center gap-1.5">
                                <MapPin class="h-3.5 w-3.5 shrink-0 text-(--ros-primary)" />
                                <span>{{ [form.address_line, form.city].filter(Boolean).join(', ') }}</span>
                            </p>
                            <p v-if="form.phone" class="flex items-center gap-1.5">
                                <Phone class="h-3.5 w-3.5 shrink-0 text-emerald-500" />
                                <span class="font-mono">{{ form.phone }}<template v-if="form.secondary_phone"> · {{ form.secondary_phone }}</template></span>
                            </p>
                            <p v-if="form.website" class="flex items-center gap-1.5 truncate">
                                <Globe class="h-3.5 w-3.5 shrink-0 text-cyan-500" />
                                <span class="truncate">{{ form.website }}</span>
                            </p>
                            <div class="flex flex-wrap gap-2 pt-1">
                                <a
                                    v-if="form.metadata.instagram_url"
                                    :href="form.metadata.instagram_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 rounded-lg border border-(--ros-border) px-2 py-1 font-semibold hover:border-(--ros-primary)"
                                >
                                    <Instagram class="h-3 w-3 text-pink-500" />
                                    Instagram
                                </a>
                                <a
                                    v-if="form.metadata.facebook_url"
                                    :href="form.metadata.facebook_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1 rounded-lg border border-(--ros-border) px-2 py-1 font-semibold hover:border-(--ros-primary)"
                                >
                                    <Share2 class="h-3 w-3 text-blue-500" />
                                    Facebook
                                </a>
                            </div>
                        </div>

                        <RouterLink
                            v-if="form.slug || auth.activeRestaurant?.slug"
                            :to="`/m/${form.slug || auth.activeRestaurant?.slug}`"
                            target="_blank"
                            class="mt-2 inline-flex w-full items-center justify-center gap-1.5 rounded-xl bg-(--ros-primary) px-4 py-2.5 text-xs font-bold text-white transition hover:bg-(--ros-primary-hover)"
                        >
                            <ExternalLink class="h-3.5 w-3.5" />
                            <span>{{ t('rest.profile.view_live_site') }}</span>
                        </RouterLink>
                    </div>
                </div>

                <!-- Logo & Cover Upload Box -->
                <div class="space-y-4 rounded-3xl p-6 text-xs" :class="darkTheme ? 'border border-slate-800 bg-slate-900/90' : 'ros-glass'">
                    <h3 class="text-sm font-bold">{{ t('rest.profile.logo_cover_title') }}</h3>
                    <div>
                        <p class="font-semibold">{{ t('rest.profile.logo_label') }}</p>
                        <img v-if="form.logo_path" :src="resolveMediaUrl(form.logo_path)" :alt="t('rest.profile.logo_label')" class="mt-2 h-20 w-20 rounded-xl border border-(--ros-border) object-cover" />
                        <label class="mt-2 inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-(--ros-border) px-3 py-2 font-semibold">
                            <Upload class="h-3.5 w-3.5 text-(--ros-primary)" />
                            <span>{{ t('rest.profile.upload_logo') }}</span>
                            <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="uploadMedia('logo', $event)" />
                        </label>
                    </div>
                    <div>
                        <p class="font-semibold">{{ t('rest.profile.cover_label') }}</p>
                        <img v-if="form.cover_path" :src="resolveMediaUrl(form.cover_path)" :alt="t('rest.profile.cover_label')" class="mt-2 h-24 w-full rounded-xl border border-(--ros-border) object-cover" />
                        <label class="mt-2 inline-flex cursor-pointer items-center gap-1.5 rounded-xl border border-(--ros-border) px-3 py-2 font-semibold">
                            <Upload class="h-3.5 w-3.5 text-(--ros-primary)" />
                            <span>{{ t('rest.profile.upload_cover') }}</span>
                            <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="uploadMedia('cover', $event)" />
                        </label>
                    </div>
                </div>
            </div>
        </div>
    </RestaurantLayout>
</template>
