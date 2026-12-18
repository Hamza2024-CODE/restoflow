<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import {
    Archive,
    CheckCircle2,
    Copy,
    ExternalLink,
    EyeOff,
    FileEdit,
    Globe,
    Layers,
    Lock,
    Palette,
    Plus,
    Star,
    Trash2,
    X,
} from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import { api } from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import type { LocaleCode, MenuSummary, MenuThemeSummary } from '@/types';

const { t, locale } = useI18n();
const router = useRouter();
const auth = useAuthStore();

const menus = ref<MenuSummary[]>([]);
const themes = ref<MenuThemeSummary[]>([]);
const loading = ref(true);
const submitting = ref(false);
const error = ref<string | null>(null);
const message = ref<string | null>(null);
const showCreateModal = ref(false);
const deleteTarget = ref<MenuSummary | null>(null);

const form = reactive({
    name_en: '',
    name_fr: '',
    name_ar: '',
    slug: '',
    theme_id: 0,
    display_mode: 'standard' as 'standard' | 'tv_signage' | 'kiosk',
    default_locale: 'en' as LocaleCode,
    is_default: false,
});

const restaurantSlug = computed(() => auth.activeRestaurant?.slug || '');

function localizedName(map: Record<string, string | undefined> | null | undefined, fallback = ''): string {
    if (!map) return fallback;
    return map[locale.value] || map.en || map.fr || map.ar || fallback;
}

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const [menusRes, themesRes] = await Promise.all([
            api.get('/restaurant/menus'),
            api.get('/restaurant/menu-themes'),
        ]);
        menus.value = menusRes.data.data || [];
        themes.value = themesRes.data.data || [];
        const firstAllowed = themes.value.find((th) => th.allowed_for_plan) || themes.value[0];
        if (!form.theme_id && firstAllowed) {
            form.theme_id = firstAllowed.id;
        }
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Failed to load menus.';
    } finally {
        loading.value = false;
    }
}

async function createMenu(): Promise<void> {
    if (submitting.value) return;
    submitting.value = true;
    error.value = null;
    message.value = null;
    try {
        const payload = {
            name: {
                en: form.name_en.trim(),
                fr: form.name_fr.trim() || undefined,
                ar: form.name_ar.trim() || undefined,
            },
            slug: form.slug.trim() || undefined,
            theme_id: form.theme_id || undefined,
            display_mode: form.display_mode,
            default_locale: form.default_locale,
            is_default: form.is_default,
        };
        const res = await api.post('/restaurant/menus', payload);
        showCreateModal.value = false;
        form.name_en = '';
        form.name_fr = '';
        form.name_ar = '';
        form.slug = '';
        form.is_default = false;
        const created: MenuSummary = res.data.data;
        await router.push(`/app/menus/${created.id}/studio`);
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to create menu.';
    } finally {
        submitting.value = false;
    }
}

async function runAction(menu: MenuSummary, action: 'publish' | 'unpublish' | 'duplicate' | 'archive'): Promise<void> {
    error.value = null;
    message.value = null;
    try {
        await api.post(`/restaurant/menus/${menu.id}/${action}`);
        if (action === 'publish') message.value = t('studio.published_success');
        if (action === 'unpublish') message.value = t('studio.unpublished_success');
        if (action === 'duplicate') message.value = t('studio.duplicated_success');
        await load();
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Action failed.';
    }
}

async function confirmDelete(): Promise<void> {
    if (!deleteTarget.value) return;
    error.value = null;
    message.value = null;
    try {
        await api.delete(`/restaurant/menus/${deleteTarget.value.id}`);
        deleteTarget.value = null;
        await load();
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to delete menu.';
    }
}

onMounted(load);
</script>

<template>
    <RestaurantLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-(--ros-text-primary) dark:text-white">
                        {{ t('studio.title') }}
                    </h1>
                    <p class="mt-1 text-sm text-(--ros-text-secondary) dark:text-slate-400">
                        {{ t('studio.subtitle') }}
                    </p>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl bg-(--ros-primary) px-4 py-2.5 text-sm font-semibold text-white shadow-xs transition hover:bg-(--ros-primary-hover)"
                    @click="showCreateModal = true"
                >
                    <Plus class="h-4 w-4" />
                    {{ t('studio.create_menu') }}
                </button>
            </div>

            <div
                v-if="message"
                class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm font-medium text-emerald-700 dark:text-emerald-300"
            >
                {{ message }}
            </div>
            <div
                v-if="error"
                class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm font-medium text-red-700 dark:text-red-300"
            >
                {{ error }}
            </div>

            <div class="rounded-xl border border-(--ros-border) bg-white px-4 py-3 text-xs text-(--ros-text-secondary) dark:border-slate-800 dark:bg-slate-900 dark:text-slate-400">
                {{ t('studio.quota_note') }}
            </div>

            <div v-if="loading" class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <div
                    v-for="idx in 2"
                    :key="idx"
                    class="h-48 animate-pulse rounded-2xl border border-(--ros-border) bg-white dark:border-slate-800 dark:bg-slate-900"
                />
            </div>

            <div
                v-else-if="menus.length === 0"
                class="rounded-2xl border border-dashed border-(--ros-border) bg-white p-12 text-center dark:border-slate-800 dark:bg-slate-900"
            >
                <Layers class="mx-auto h-10 w-10 text-(--ros-text-secondary)" />
                <p class="mt-3 text-sm font-medium text-(--ros-text-secondary)">{{ t('studio.empty_menus') }}</p>
            </div>

            <div v-else class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <article
                    v-for="menu in menus"
                    :key="menu.id"
                    class="flex flex-col justify-between rounded-2xl border border-(--ros-border) bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900"
                >
                    <div>
                        <div class="flex flex-wrap items-start justify-between gap-2">
                            <div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <h2 class="text-lg font-bold text-(--ros-text-primary) dark:text-white">
                                        {{ localizedName(menu.name, menu.slug) }}
                                    </h2>
                                    <span
                                        v-if="menu.is_default"
                                        class="inline-flex items-center gap-1 rounded-full bg-blue-500/10 px-2.5 py-0.5 text-[11px] font-semibold text-blue-600 dark:text-blue-400"
                                    >
                                        <Star class="h-3 w-3" /> {{ t('studio.default_badge') }}
                                    </span>
                                </div>
                                <p class="mt-0.5 font-mono text-xs text-(--ros-text-secondary)">/{{ menu.slug }}</p>
                            </div>

                            <span
                                class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-semibold"
                                :class="{
                                    'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300': menu.status === 'published',
                                    'border-amber-500/30 bg-amber-500/10 text-amber-700 dark:text-amber-300': menu.status === 'draft',
                                    'border-slate-500/30 bg-slate-500/10 text-slate-600 dark:text-slate-400': menu.status === 'archived',
                                }"
                            >
                                <CheckCircle2 v-if="menu.status === 'published'" class="h-3.5 w-3.5" />
                                <FileEdit v-else-if="menu.status === 'draft'" class="h-3.5 w-3.5" />
                                <Archive v-else class="h-3.5 w-3.5" />
                                {{
                                    menu.status === 'published'
                                        ? t('studio.status_published')
                                        : menu.status === 'archived'
                                          ? t('studio.status_archived')
                                          : t('studio.status_draft')
                                }}
                            </span>
                        </div>

                        <div class="mt-4 flex flex-wrap gap-3 text-xs text-(--ros-text-secondary) dark:text-slate-400">
                            <span v-if="menu.theme" class="inline-flex items-center gap-1">
                                <Palette class="h-3.5 w-3.5 text-(--ros-primary)" /> {{ menu.theme.name }}
                            </span>
                            <span>{{ menu.menu_categories_count ?? 0 }} {{ t('studio.categories_order') }}</span>
                            <span>{{ menu.menu_products_count ?? 0 }} {{ t('studio.products_order') }}</span>
                            <span>{{ menu.versions_count ?? 0 }} {{ t('studio.tab_versions') }}</span>
                        </div>
                    </div>

                    <div class="mt-5 flex flex-wrap items-center gap-2 border-t border-(--ros-border) pt-4 dark:border-slate-800">
                        <RouterLink
                            :to="`/app/menus/${menu.id}/studio`"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-(--ros-primary) px-3.5 py-2 text-xs font-semibold text-white transition hover:bg-(--ros-primary-hover)"
                        >
                            <Palette class="h-3.5 w-3.5" />
                            {{ t('studio.open_studio') }}
                        </RouterLink>

                        <RouterLink
                            v-if="menu.status === 'published' && restaurantSlug"
                            :to="`/m/${restaurantSlug}/${menu.slug}`"
                            target="_blank"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-(--ros-border) px-3 py-2 text-xs font-semibold text-(--ros-text-primary) transition hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                        >
                            <ExternalLink class="h-3.5 w-3.5" />
                            {{ t('studio.view_public') }}
                        </RouterLink>

                        <button
                            v-if="menu.status !== 'published'"
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-emerald-500/40 bg-emerald-500/10 px-3 py-2 text-xs font-semibold text-emerald-700 transition hover:bg-emerald-500/20 dark:text-emerald-300"
                            @click="runAction(menu, 'publish')"
                        >
                            <Globe class="h-3.5 w-3.5" />
                            {{ t('studio.publish') }}
                        </button>
                        <button
                            v-else
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-(--ros-border) px-3 py-2 text-xs font-semibold text-(--ros-text-secondary) transition hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                            @click="runAction(menu, 'unpublish')"
                        >
                            <EyeOff class="h-3.5 w-3.5" />
                            {{ t('studio.unpublish') }}
                        </button>

                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl border border-(--ros-border) px-3 py-2 text-xs font-semibold text-(--ros-text-secondary) transition hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                            @click="runAction(menu, 'duplicate')"
                        >
                            <Copy class="h-3.5 w-3.5" />
                            {{ t('studio.duplicate') }}
                        </button>

                        <button
                            type="button"
                            class="inline-flex items-center gap-1 rounded-xl border border-red-500/30 px-2.5 py-2 text-xs font-semibold text-red-600 transition hover:bg-red-500/10 ms-auto"
                            @click="deleteTarget = menu"
                        >
                            <Trash2 class="h-3.5 w-3.5" />
                        </button>
                    </div>
                </article>
            </div>
        </div>

        <!-- CREATE MENU MODAL -->
        <div
            v-if="showCreateModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4"
            role="dialog"
            aria-modal="true"
        >
            <form
                class="max-h-[90vh] w-full max-w-lg overflow-y-auto rounded-2xl border border-(--ros-border) bg-white p-6 shadow-2xl dark:border-slate-800 dark:bg-slate-900"
                @submit.prevent="createMenu"
            >
                <div class="flex items-center justify-between border-b border-(--ros-border) pb-3 dark:border-slate-800">
                    <h2 class="text-lg font-bold text-(--ros-text-primary) dark:text-white">{{ t('studio.create_menu') }}</h2>
                    <button type="button" class="rounded-lg p-1 text-slate-400 hover:text-slate-600" @click="showCreateModal = false">
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <div class="mt-4 space-y-4">
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('studio.menu_name_en') }} *</label>
                        <input
                            v-model="form.name_en"
                            required
                            minlength="2"
                            type="text"
                            class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                        />
                    </div>
                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('studio.menu_name_fr') }}</label>
                            <input
                                v-model="form.name_fr"
                                type="text"
                                class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                            />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('studio.menu_name_ar') }}</label>
                            <input
                                v-model="form.name_ar"
                                dir="rtl"
                                type="text"
                                class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                            />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('studio.display_mode') }}</label>
                            <select
                                v-model="form.display_mode"
                                class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                            >
                                <option value="standard">{{ t('studio.display_standard') }}</option>
                                <option value="tv_signage">{{ t('studio.display_tv') }}</option>
                                <option value="kiosk">{{ t('studio.display_kiosk') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('studio.default_locale') }}</label>
                            <select
                                v-model="form.default_locale"
                                class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800"
                            >
                                <option value="en">English (EN)</option>
                                <option value="fr">Francais (FR)</option>
                                <option value="ar">العربية (AR)</option>
                            </select>
                        </div>
                    </div>

                    <div>
                        <label class="mb-1.5 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('studio.theme_select') }}</label>
                        <div class="space-y-2">
                            <button
                                v-for="th in themes"
                                :key="th.id"
                                type="button"
                                :disabled="!th.allowed_for_plan"
                                class="flex w-full items-center justify-between rounded-xl border p-3 text-start transition"
                                :class="
                                    form.theme_id === th.id
                                        ? 'border-(--ros-primary) bg-blue-500/5'
                                        : 'border-(--ros-border) dark:border-slate-700'
                                "
                                @click="form.theme_id = th.id"
                            >
                                <div>
                                    <p class="text-sm font-semibold text-(--ros-text-primary) dark:text-white">{{ th.name }}</p>
                                    <p v-if="th.description" class="text-xs text-(--ros-text-secondary)">{{ th.description }}</p>
                                </div>
                                <span
                                    v-if="!th.allowed_for_plan"
                                    class="inline-flex items-center gap-1 rounded-full bg-amber-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-amber-700"
                                >
                                    <Lock class="h-3 w-3" /> {{ t('studio.pro_locked') }}
                                </span>
                            </button>
                        </div>
                    </div>

                    <label class="flex items-center gap-2 text-xs font-medium text-(--ros-text-primary) dark:text-slate-300">
                        <input v-model="form.is_default" type="checkbox" class="rounded border-(--ros-border)" />
                        {{ t('studio.set_default') }}
                    </label>
                </div>

                <div class="mt-6 flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-xl border border-(--ros-border) px-4 py-2 text-xs font-semibold text-(--ros-text-secondary) dark:border-slate-700"
                        @click="showCreateModal = false"
                    >
                        {{ t('common.cancel') }}
                    </button>
                    <button
                        type="submit"
                        :disabled="submitting"
                        class="rounded-xl bg-(--ros-primary) px-4 py-2 text-xs font-semibold text-white hover:bg-(--ros-primary-hover) disabled:opacity-50"
                    >
                        {{ t('studio.create_menu') }}
                    </button>
                </div>
            </form>
        </div>

        <!-- DELETE CONFIRM MODAL -->
        <div
            v-if="deleteTarget"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4"
            role="dialog"
            aria-modal="true"
        >
            <div class="w-full max-w-md rounded-2xl border border-(--ros-border) bg-white p-6 shadow-2xl dark:border-slate-800 dark:bg-slate-900">
                <h3 class="text-base font-bold text-(--ros-text-primary) dark:text-white">{{ t('rest.confirm_delete') }}</h3>
                <p class="mt-2 text-sm text-(--ros-text-secondary)">{{ t('studio.delete_confirm') }}</p>
                <div class="mt-5 flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-xl border border-(--ros-border) px-4 py-2 text-xs font-semibold"
                        @click="deleteTarget = null"
                    >
                        {{ t('common.cancel') }}
                    </button>
                    <button
                        type="button"
                        class="rounded-xl bg-red-600 px-4 py-2 text-xs font-semibold text-white hover:bg-red-700"
                        @click="confirmDelete"
                    >
                        {{ t('studio.delete_menu') }}
                    </button>
                </div>
            </div>
        </div>
    </RestaurantLayout>
</template>
