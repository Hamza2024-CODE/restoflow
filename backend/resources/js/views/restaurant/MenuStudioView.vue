<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import {
    ArrowDown,
    ArrowLeft,
    ArrowUp,
    Check,
    ExternalLink,
    Eye,
    EyeOff,
    Globe,
    GripVertical,
    History,
    Layers,
    ListOrdered,
    Lock,
    Monitor,
    Palette,
    RotateCcw,
    Save,
    Smartphone,
    Sparkles,
    Star,
    Tablet,
    Tv,
    Upload,
} from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import MenuRenderer from '@/components/menu/MenuRenderer.vue';
import { api } from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import type {
    LocaleCode,
    MenuSectionConfig,
    MenuStudioConfig,
    MenuSummary,
    MenuThemeSummary,
    PublicMenuCategory,
} from '@/types';

const route = useRoute();
const { t } = useI18n();
const auth = useAuthStore();

const HEADING_FONTS = ['Playfair Display', 'Cormorant Garamond', 'Plus Jakarta Sans', 'Inter', 'Lora', 'DM Sans', 'Cairo'];
const BODY_FONTS = ['Plus Jakarta Sans', 'Inter', 'DM Sans', 'Cairo', 'Tajawal'];
const ARABIC_FONTS = ['Cairo', 'Tajawal'];
const DAYS = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as const;

const defaultConfig = (): MenuStudioConfig => ({
    schema_version: 1,
    tier: 'standard',
    palette: {
        background: '#F8FAFC',
        surface: '#FFFFFF',
        primary: '#3B82F6',
        accent: '#06B6D4',
        text: '#0F172A',
        muted: '#64748B',
    },
    typography: {
        heading_font: 'Plus Jakarta Sans',
        body_font: 'Inter',
        arabic_font: 'Cairo',
    },
    layout: {
        category_style: 'sticky_pills',
        card_style: 'elevated_horizontal',
        image_position: 'left',
        button_style: 'rounded',
        columns_desktop: 2,
        columns_tv: 3,
        show_logo: true,
        show_search: true,
        show_prices: true,
        show_descriptions: true,
        show_prep_time: true,
    },
    branding: {
        logo_position: 'start',
        banner_image_path: null,
        banner_title: { en: '', fr: '', ar: '' },
        banner_subtitle: { en: '', fr: '', ar: '' },
    },
    sections: [
        { id: 'header', type: 'header', visible: true, show_logo: true, show_search: true, show_hours: true },
        { id: 'banner', type: 'banner', visible: true },
        { id: 'featured', type: 'featured_row', visible: true },
        { id: 'categories', type: 'category_nav', visible: true },
        { id: 'catalog', type: 'product_grid', visible: true },
        { id: 'promo', type: 'promo_block', visible: false },
        { id: 'footer', type: 'footer', visible: true },
    ],
    animations: {
        preset: 'subtle_fade',
        duration_ms: 260,
    },
});

const menu = ref<MenuSummary | null>(null);
const themes = ref<MenuThemeSummary[]>([]);
const menuCategories = ref<any[]>([]);
const menuProducts = ref<any[]>([]);
const loading = ref(true);
const saving = ref(false);
const publishing = ref(false);
const uploadingBanner = ref(false);
const message = ref<string | null>(null);
const error = ref<string | null>(null);

const activeTab = ref<'design' | 'sections' | 'catalog' | 'seo' | 'versions'>('design');
const previewDevice = ref<'mobile' | 'tablet' | 'desktop' | 'tv'>('mobile');
const previewLocale = ref<LocaleCode>('en');
const changeSummary = ref('');
const dragSectionIdx = ref<number | null>(null);
const dragCategoryIdx = ref<number | null>(null);
const dragProductIdx = ref<number | null>(null);

const draftConfig = ref<MenuStudioConfig>(defaultConfig());
const metaForm = reactive({
    name_en: '',
    name_fr: '',
    name_ar: '',
    display_mode: 'standard' as 'standard' | 'tv_signage' | 'kiosk',
    default_locale: 'en' as LocaleCode,
    is_default: false,
    seo_title_en: '',
    seo_title_fr: '',
    seo_title_ar: '',
    seo_desc_en: '',
    seo_desc_fr: '',
    seo_desc_ar: '',
    schedule_enabled: false,
    schedule_days: ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'] as string[],
    schedule_start: '09:00',
    schedule_end: '23:00',
});

function hydrateFromWorkspace(data: any): void {
    menu.value = data.menu;
    themes.value = data.themes || [];
    menuCategories.value = data.menu_categories || [];
    menuProducts.value = data.menu_products || [];

    const m: MenuSummary = data.menu;
    const raw = (m.draft_config || m.theme?.default_schema || defaultConfig()) as MenuStudioConfig;
    const base = defaultConfig();
    draftConfig.value = {
        ...base,
        ...JSON.parse(JSON.stringify(raw)),
        palette: { ...base.palette, ...(raw.palette || {}) },
        typography: { ...base.typography, ...(raw.typography || {}) },
        layout: { ...base.layout, ...(raw.layout || {}) },
        branding: {
            ...base.branding,
            ...(raw.branding || {}),
            banner_title: { en: '', fr: '', ar: '', ...(raw.branding?.banner_title || {}) },
            banner_subtitle: { en: '', fr: '', ar: '', ...(raw.branding?.banner_subtitle || {}) },
        },
        animations: { ...base.animations, ...(raw.animations || {}) },
        sections: Array.isArray(raw.sections) && raw.sections.length > 0 ? JSON.parse(JSON.stringify(raw.sections)) : base.sections,
    };

    metaForm.name_en = m.name?.en || '';
    metaForm.name_fr = m.name?.fr || '';
    metaForm.name_ar = m.name?.ar || '';
    metaForm.display_mode = m.display_mode || 'standard';
    metaForm.default_locale = m.default_locale || 'en';
    metaForm.is_default = Boolean(m.is_default);
    metaForm.seo_title_en = m.seo_meta?.title?.en || '';
    metaForm.seo_title_fr = m.seo_meta?.title?.fr || '';
    metaForm.seo_title_ar = m.seo_meta?.title?.ar || '';
    metaForm.seo_desc_en = m.seo_meta?.description?.en || '';
    metaForm.seo_desc_fr = m.seo_meta?.description?.fr || '';
    metaForm.seo_desc_ar = m.seo_meta?.description?.ar || '';
    metaForm.schedule_enabled = Boolean(m.availability_schedule?.enabled);
    metaForm.schedule_days = m.availability_schedule?.days?.length
        ? [...m.availability_schedule.days]
        : ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'];
    metaForm.schedule_start = m.availability_schedule?.start || '09:00';
    metaForm.schedule_end = m.availability_schedule?.end || '23:00';

    if (m.default_locale) {
        previewLocale.value = m.default_locale;
    }
}

async function loadWorkspace(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const res = await api.get(`/restaurant/menus/${route.params.id}`);
        hydrateFromWorkspace(res.data);
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Failed to load Menu Studio workspace.';
    } finally {
        loading.value = false;
    }
}

function applyThemePreset(th: MenuThemeSummary): void {
    if (!th.allowed_for_plan || !menu.value) return;
    menu.value.theme_id = th.id;
    const schema = JSON.parse(JSON.stringify(th.default_schema)) as MenuStudioConfig;
    const currentBanner = draftConfig.value.branding?.banner_image_path || null;
    draftConfig.value = {
        ...defaultConfig(),
        ...schema,
        branding: {
            ...(defaultConfig().branding || {}),
            ...(schema.branding || {}),
            banner_image_path: currentBanner,
        },
    };
}

function moveSection(index: number, delta: -1 | 1): void {
    const target = index + delta;
    const list = draftConfig.value.sections;
    if (target < 0 || target >= list.length) return;
    const [item] = list.splice(index, 1);
    list.splice(target, 0, item);
}

function onSectionDrop(targetIdx: number): void {
    if (dragSectionIdx.value === null || dragSectionIdx.value === targetIdx) return;
    const list = draftConfig.value.sections;
    const [item] = list.splice(dragSectionIdx.value, 1);
    list.splice(targetIdx, 0, item);
    dragSectionIdx.value = null;
}

function moveCategory(index: number, delta: -1 | 1): void {
    const target = index + delta;
    if (target < 0 || target >= menuCategories.value.length) return;
    const [item] = menuCategories.value.splice(index, 1);
    menuCategories.value.splice(target, 0, item);
}

function onCategoryDrop(targetIdx: number): void {
    if (dragCategoryIdx.value === null || dragCategoryIdx.value === targetIdx) return;
    const [item] = menuCategories.value.splice(dragCategoryIdx.value, 1);
    menuCategories.value.splice(targetIdx, 0, item);
    dragCategoryIdx.value = null;
}

function moveProduct(index: number, delta: -1 | 1): void {
    const target = index + delta;
    if (target < 0 || target >= menuProducts.value.length) return;
    const [item] = menuProducts.value.splice(index, 1);
    menuProducts.value.splice(target, 0, item);
}

function onProductDrop(targetIdx: number): void {
    if (dragProductIdx.value === null || dragProductIdx.value === targetIdx) return;
    const [item] = menuProducts.value.splice(dragProductIdx.value, 1);
    menuProducts.value.splice(targetIdx, 0, item);
    dragProductIdx.value = null;
}

function buildCatalogOrderPayload() {
    return {
        categories: menuCategories.value.map((mc, idx) => ({
            category_id: mc.category_id,
            sort_order: idx + 1,
            is_visible: Boolean(mc.is_visible),
        })),
        products: menuProducts.value.map((mp, idx) => ({
            product_id: mp.product_id,
            sort_order: idx + 1,
            is_visible: Boolean(mp.is_visible),
            is_featured: Boolean(mp.is_featured),
        })),
    };
}

async function saveDraft(): Promise<boolean> {
    if (!menu.value || saving.value) return false;
    saving.value = true;
    error.value = null;
    message.value = null;
    try {
        const res = await api.patch(`/restaurant/menus/${menu.value.id}/draft`, {
            name: {
                en: metaForm.name_en.trim() || menu.value.name?.en || 'Menu',
                fr: metaForm.name_fr.trim() || undefined,
                ar: metaForm.name_ar.trim() || undefined,
            },
            theme_id: menu.value.theme_id || undefined,
            display_mode: metaForm.display_mode,
            default_locale: metaForm.default_locale,
            is_default: metaForm.is_default,
            seo_meta: {
                title: { en: metaForm.seo_title_en, fr: metaForm.seo_title_fr, ar: metaForm.seo_title_ar },
                description: { en: metaForm.seo_desc_en, fr: metaForm.seo_desc_fr, ar: metaForm.seo_desc_ar },
            },
            availability_schedule: {
                enabled: metaForm.schedule_enabled,
                days: metaForm.schedule_days,
                start: metaForm.schedule_start,
                end: metaForm.schedule_end,
            },
            draft_config: draftConfig.value,
            change_summary: changeSummary.value.trim() || undefined,
            ...buildCatalogOrderPayload(),
        });
        menu.value = res.data.data;
        changeSummary.value = '';
        message.value = t('studio.draft_saved');
        return true;
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to save draft.';
        return false;
    } finally {
        saving.value = false;
    }
}

async function saveCatalogOrder(): Promise<void> {
    if (!menu.value) return;
    error.value = null;
    message.value = null;
    try {
        const res = await api.patch(`/restaurant/menus/${menu.value.id}/catalog-order`, buildCatalogOrderPayload());
        hydrateFromWorkspace(res.data);
        message.value = t('studio.order_saved');
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Failed to save item order.';
    }
}

async function publishMenu(): Promise<void> {
    if (!menu.value || publishing.value) return;
    publishing.value = true;
    error.value = null;
    message.value = null;
    try {
        const saved = await saveDraft();
        if (!saved) return;
        const res = await api.post(`/restaurant/menus/${menu.value.id}/publish`, {
            change_summary: changeSummary.value.trim() || 'Published from Menu Studio',
        });
        menu.value = res.data.data;
        message.value = t('studio.published_success');
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to publish menu.';
    } finally {
        publishing.value = false;
    }
}

async function restoreVersion(versionId: number): Promise<void> {
    if (!menu.value) return;
    error.value = null;
    message.value = null;
    try {
        await api.post(`/restaurant/menus/${menu.value.id}/versions/${versionId}/restore`);
        await loadWorkspace();
        message.value = t('studio.restored_success');
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to restore version.';
    }
}

async function onBannerFileChange(event: Event): Promise<void> {
    if (!menu.value) return;
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;

    uploadingBanner.value = true;
    error.value = null;
    try {
        const fd = new FormData();
        fd.append('file', file);
        const res = await api.post(`/restaurant/menus/${menu.value.id}/banner`, fd, {
            headers: { 'Content-Type': 'multipart/form-data' },
        });
        const updated: MenuSummary = res.data.data;
        if (updated.draft_config?.branding?.banner_image_path && draftConfig.value.branding) {
            draftConfig.value.branding.banner_image_path = updated.draft_config.branding.banner_image_path;
        }
        message.value = t('studio.banner_uploaded');
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Banner upload failed.';
    } finally {
        uploadingBanner.value = false;
        input.value = '';
    }
}

function sectionLabel(section: MenuSectionConfig): string {
    const map: Record<string, string> = {
        header: t('studio.sec_header'),
        banner: t('studio.sec_banner'),
        featured_row: t('studio.sec_featured_row'),
        category_nav: t('studio.sec_category_nav'),
        product_grid: t('studio.sec_product_grid'),
        promo_block: t('studio.sec_promo_block'),
        footer: t('studio.sec_footer'),
    };
    return map[section.type] || section.type;
}

function toggleDay(day: string): void {
    const idx = metaForm.schedule_days.indexOf(day);
    if (idx >= 0) metaForm.schedule_days.splice(idx, 1);
    else metaForm.schedule_days.push(day);
}

const previewRestaurant = computed(() => ({
    slug: auth.activeRestaurant?.slug || 'preview-restaurant',
    name: auth.activeRestaurant?.name || 'Restaurant Preview',
    translations: auth.activeRestaurant?.translations || null,
    logo_path: null,
    cover_path: null,
    city: auth.activeRestaurant?.city || 'Algiers',
    address_line: null,
    phone: auth.activeRestaurant?.phone || null,
    currency_code: auth.activeRestaurant?.currency_code || 'DZD',
    currency_minor_unit: auth.activeRestaurant?.currency_minor_unit ?? 2,
    default_locale: auth.activeRestaurant?.default_locale || 'en',
    opening_hours: null,
}));

const liveCategories = computed<PublicMenuCategory[]>(() => {
    const productsByCategory: Record<number, any[]> = {};
    for (const mp of menuProducts.value) {
        if (!mp.is_visible || !mp.product) continue;
        const p = mp.product;
        const catId = mp.category_id;
        productsByCategory[catId] ??= [];
        productsByCategory[catId].push({
            uuid: p.uuid || String(p.id),
            name: p.name || { en: 'Product' },
            description: p.description || null,
            base_price_minor: p.base_price_minor ?? 0,
            compare_at_price_minor: p.compare_at_price_minor ?? null,
            prep_time_minutes: p.prep_time_minutes ?? null,
            calories: p.calories ?? null,
            allergens: p.allergens || [],
            tags: p.tags || [],
            is_available: Boolean(p.is_available),
            is_featured: Boolean(mp.is_featured),
            images: (p.images || []).map((img: any) => ({
                path: img.path,
                alt_text: img.alt_text,
                is_primary: Boolean(img.is_primary),
            })),
            variations: p.variations || [],
            extras: p.extras || [],
        });
    }

    return menuCategories.value
        .filter((mc) => mc.is_visible && mc.category)
        .map((mc) => ({
            id: mc.category_id,
            name: mc.category.name || { en: 'Category' },
            description: mc.category.description || null,
            image_path: mc.category.image_path || null,
            products: productsByCategory[mc.category_id] || [],
        }));
});

const previewFrameClass = computed(() => {
    if (previewDevice.value === 'mobile') return 'w-[390px] max-w-full';
    if (previewDevice.value === 'tablet') return 'w-[768px] max-w-full';
    if (previewDevice.value === 'tv') return 'w-full max-w-[1440px] aspect-video overflow-y-auto';
    return 'w-full';
});

onMounted(loadWorkspace);
</script>

<template>
    <RestaurantLayout>
        <div class="space-y-4">
            <!-- STUDIO TOP BAR -->
            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-(--ros-border) bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <div class="flex items-center gap-3">
                    <RouterLink
                        to="/app/menus"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-(--ros-border) px-3 py-2 text-xs font-semibold text-(--ros-text-secondary) transition hover:bg-slate-100 dark:border-slate-700 dark:text-slate-300 dark:hover:bg-slate-800"
                    >
                        <ArrowLeft class="h-3.5 w-3.5 rtl:rotate-180" />
                        {{ t('studio.back_to_menus') }}
                    </RouterLink>
                    <div v-if="menu">
                        <h1 class="text-base font-bold text-(--ros-text-primary) dark:text-white">
                            {{ metaForm.name_en || menu.slug }}
                        </h1>
                        <p class="font-mono text-[11px] text-(--ros-text-secondary)">/{{ menu.slug }} · {{ menu.status }}</p>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <input
                        v-model="changeSummary"
                        type="text"
                        :placeholder="t('studio.change_summary')"
                        class="hidden w-48 rounded-xl border border-(--ros-border) px-3 py-2 text-xs sm:block dark:border-slate-700 dark:bg-slate-800"
                    />
                    <RouterLink
                        v-if="menu?.status === 'published' && auth.activeRestaurant?.slug"
                        :to="`/m/${auth.activeRestaurant.slug}/${menu.slug}`"
                        target="_blank"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-(--ros-border) px-3 py-2 text-xs font-semibold text-(--ros-text-primary) transition hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        <ExternalLink class="h-3.5 w-3.5" />
                        {{ t('studio.view_public') }}
                    </RouterLink>
                    <button
                        type="button"
                        :disabled="saving || !menu"
                        class="inline-flex items-center gap-1.5 rounded-xl border border-(--ros-border) bg-slate-50 px-3.5 py-2 text-xs font-semibold text-(--ros-text-primary) transition hover:bg-slate-100 disabled:opacity-50 dark:border-slate-700 dark:bg-slate-800 dark:text-white"
                        @click="saveDraft"
                    >
                        <Save class="h-3.5 w-3.5" />
                        {{ saving ? t('studio.saving') : t('studio.save_draft') }}
                    </button>
                    <button
                        type="button"
                        :disabled="publishing || !menu"
                        class="inline-flex items-center gap-1.5 rounded-xl bg-(--ros-primary) px-4 py-2 text-xs font-semibold text-white transition hover:bg-(--ros-primary-hover) disabled:opacity-50"
                        @click="publishMenu"
                    >
                        <Globe class="h-3.5 w-3.5" />
                        {{ publishing ? t('studio.publishing') : t('studio.publish') }}
                    </button>
                </div>
            </div>

            <div
                v-if="message"
                class="rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-2.5 text-xs font-semibold text-emerald-700 dark:text-emerald-300"
            >
                {{ message }}
            </div>
            <div
                v-if="error"
                class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-2.5 text-xs font-semibold text-red-700 dark:text-red-300"
            >
                {{ error }}
            </div>

            <div v-if="loading" class="h-96 animate-pulse rounded-2xl border border-(--ros-border) bg-white dark:border-slate-800 dark:bg-slate-900" />

            <!-- STUDIO SPLIT WORKSPACE -->
            <div v-else-if="menu" class="grid grid-cols-1 gap-5 xl:grid-cols-12">
                <!-- LEFT CONTROLS PANE -->
                <div class="xl:col-span-5 space-y-4">
                    <div class="flex flex-wrap gap-1 rounded-2xl border border-(--ros-border) bg-white p-1.5 dark:border-slate-800 dark:bg-slate-900">
                        <button
                            v-for="tab in [
                                { id: 'design', icon: Palette, label: t('studio.tab_design') },
                                { id: 'sections', icon: Layers, label: t('studio.tab_sections') },
                                { id: 'catalog', icon: ListOrdered, label: t('studio.tab_catalog') },
                                { id: 'seo', icon: Globe, label: t('studio.tab_seo_schedule') },
                                { id: 'versions', icon: History, label: t('studio.tab_versions') },
                            ]"
                            :key="tab.id"
                            type="button"
                            class="inline-flex flex-1 items-center justify-center gap-1.5 rounded-xl px-2.5 py-2 text-xs font-semibold transition"
                            :class="
                                activeTab === tab.id
                                    ? 'bg-(--ros-primary) text-white'
                                    : 'text-(--ros-text-secondary) hover:bg-slate-100 dark:text-slate-400 dark:hover:bg-slate-800'
                            "
                            @click="activeTab = tab.id as any"
                        >
                            <component :is="tab.icon" class="h-3.5 w-3.5" />
                            <span>{{ tab.label }}</span>
                        </button>
                    </div>

                    <div class="max-h-[75vh] space-y-5 overflow-y-auto rounded-2xl border border-(--ros-border) bg-white p-5 dark:border-slate-800 dark:bg-slate-900">
                        <!-- TAB 1: DESIGN -->
                        <template v-if="activeTab === 'design'">
                            <div>
                                <p class="mb-2 text-xs font-bold uppercase tracking-wider text-(--ros-text-secondary)">
                                    {{ t('studio.theme_select') }}
                                </p>
                                <div class="space-y-2">
                                    <div
                                        v-for="th in themes"
                                        :key="th.id"
                                        class="flex items-center justify-between rounded-xl border p-3"
                                        :class="
                                            menu.theme_id === th.id
                                                ? 'border-(--ros-primary) bg-blue-500/5'
                                                : 'border-(--ros-border) dark:border-slate-800'
                                        "
                                    >
                                        <div>
                                            <p class="text-xs font-bold text-(--ros-text-primary) dark:text-white">{{ th.name }}</p>
                                            <p class="text-[11px] text-(--ros-text-secondary)">{{ th.description }}</p>
                                        </div>
                                        <button
                                            type="button"
                                            :disabled="!th.allowed_for_plan"
                                            class="inline-flex items-center gap-1 rounded-lg border border-(--ros-border) px-2.5 py-1.5 text-[11px] font-semibold transition hover:bg-slate-100 disabled:opacity-50 dark:border-slate-700"
                                            @click="applyThemePreset(th)"
                                        >
                                            <Lock v-if="!th.allowed_for_plan" class="h-3 w-3 text-amber-600" />
                                            <Check v-else-if="menu.theme_id === th.id" class="h-3 w-3 text-(--ros-primary)" />
                                            {{ th.allowed_for_plan ? t('studio.apply_theme') : t('studio.pro_locked') }}
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <p class="mb-2 text-xs font-bold uppercase tracking-wider text-(--ros-text-secondary)">
                                    {{ t('studio.palette_title') }}
                                </p>
                                <div class="grid grid-cols-2 gap-3">
                                    <label
                                        v-for="c in [
                                            { key: 'background', label: t('studio.color_bg') },
                                            { key: 'surface', label: t('studio.color_surface') },
                                            { key: 'primary', label: t('studio.color_primary') },
                                            { key: 'accent', label: t('studio.color_accent') },
                                            { key: 'text', label: t('studio.color_text') },
                                            { key: 'muted', label: t('studio.color_muted') },
                                        ]"
                                        :key="c.key"
                                        class="flex items-center justify-between rounded-xl border border-(--ros-border) px-3 py-2 text-xs dark:border-slate-700"
                                    >
                                        <span class="font-medium text-(--ros-text-primary) dark:text-slate-200">{{ c.label }}</span>
                                        <input
                                            v-model="(draftConfig.palette as any)[c.key]"
                                            type="color"
                                            class="h-7 w-9 cursor-pointer rounded border-0 bg-transparent"
                                        />
                                    </label>
                                </div>
                            </div>

                            <div>
                                <p class="mb-2 text-xs font-bold uppercase tracking-wider text-(--ros-text-secondary)">
                                    {{ t('studio.typography_title') }}
                                </p>
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-3">
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold text-(--ros-text-secondary)">{{ t('studio.font_heading') }}</label>
                                        <select v-model="draftConfig.typography.heading_font" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-800">
                                            <option v-for="f in HEADING_FONTS" :key="f" :value="f">{{ f }}</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold text-(--ros-text-secondary)">{{ t('studio.font_body') }}</label>
                                        <select v-model="draftConfig.typography.body_font" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-800">
                                            <option v-for="f in BODY_FONTS" :key="f" :value="f">{{ f }}</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold text-(--ros-text-secondary)">{{ t('studio.font_arabic') }}</label>
                                        <select v-model="draftConfig.typography.arabic_font" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-800">
                                            <option v-for="f in ARABIC_FONTS" :key="f" :value="f">{{ f }}</option>
                                        </select>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <p class="mb-2 text-xs font-bold uppercase tracking-wider text-(--ros-text-secondary)">
                                    {{ t('studio.layout_title') }}
                                </p>
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold text-(--ros-text-secondary)">{{ t('studio.category_style') }}</label>
                                        <select v-model="draftConfig.layout.category_style" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-800">
                                            <option value="sticky_pills">{{ t('studio.cat_sticky_pills') }}</option>
                                            <option value="tabs_underline">{{ t('studio.cat_tabs_underline') }}</option>
                                            <option value="sidebar_list">{{ t('studio.cat_sidebar_list') }}</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold text-(--ros-text-secondary)">{{ t('studio.card_style') }}</label>
                                        <select v-model="draftConfig.layout.card_style" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-800">
                                            <option value="elevated_horizontal">{{ t('studio.card_elevated') }}</option>
                                            <option value="bordered_compact">{{ t('studio.card_bordered') }}</option>
                                            <option value="clean_photo_card">{{ t('studio.card_clean_photo') }}</option>
                                            <option value="minimal_text">{{ t('studio.card_minimal') }}</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold text-(--ros-text-secondary)">{{ t('studio.image_position') }}</label>
                                        <select v-model="draftConfig.layout.image_position" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-800">
                                            <option value="left">{{ t('studio.img_left') }}</option>
                                            <option value="right">{{ t('studio.img_right') }}</option>
                                            <option value="top">{{ t('studio.img_top') }}</option>
                                            <option value="hidden">{{ t('studio.img_hidden') }}</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold text-(--ros-text-secondary)">{{ t('studio.button_style') }}</label>
                                        <select v-model="draftConfig.layout.button_style" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-800">
                                            <option value="rounded">{{ t('studio.btn_rounded') }}</option>
                                            <option value="pill">{{ t('studio.btn_pill') }}</option>
                                            <option value="sharp">{{ t('studio.btn_sharp') }}</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold text-(--ros-text-secondary)">{{ t('studio.columns_desktop') }}</label>
                                        <input v-model.number="draftConfig.layout.columns_desktop" type="number" min="1" max="4" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold text-(--ros-text-secondary)">{{ t('studio.columns_tv') }}</label>
                                        <input v-model.number="draftConfig.layout.columns_tv" type="number" min="2" max="4" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                    </div>
                                </div>
                            </div>

                            <div>
                                <p class="mb-2 text-xs font-bold uppercase tracking-wider text-(--ros-text-secondary)">
                                    {{ t('studio.animations_title') }}
                                </p>
                                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold text-(--ros-text-secondary)">{{ t('studio.anim_preset') }}</label>
                                        <select v-model="draftConfig.animations.preset" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-2 text-xs dark:border-slate-700 dark:bg-slate-800">
                                            <option value="none">{{ t('studio.anim_none') }}</option>
                                            <option value="subtle_fade">{{ t('studio.anim_fade') }}</option>
                                            <option value="slide_up">{{ t('studio.anim_slide') }}</option>
                                            <option value="scale_in">{{ t('studio.anim_scale') }}</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold text-(--ros-text-secondary)">
                                            {{ t('studio.anim_duration') }}: {{ draftConfig.animations.duration_ms }}
                                        </label>
                                        <input v-model.number="draftConfig.animations.duration_ms" type="range" min="100" max="600" step="20" class="mt-2 w-full" />
                                    </div>
                                </div>
                            </div>
                        </template>

                        <!-- TAB 2: SECTIONS & BRANDING -->
                        <template v-else-if="activeTab === 'sections'">
                            <p class="text-xs text-(--ros-text-secondary)">{{ t('studio.sections_hint') }}</p>

                            <div class="space-y-2">
                                <div
                                    v-for="(sec, idx) in draftConfig.sections"
                                    :key="sec.id"
                                    draggable="true"
                                    class="flex items-center justify-between gap-2 rounded-xl border border-(--ros-border) bg-slate-50/70 px-3 py-2.5 dark:border-slate-800 dark:bg-slate-800/50"
                                    @dragstart="dragSectionIdx = idx"
                                    @dragover.prevent
                                    @drop="onSectionDrop(idx)"
                                >
                                    <div class="flex items-center gap-2">
                                        <GripVertical class="h-4 w-4 cursor-grab text-slate-400" :aria-label="t('studio.drag_hint')" />
                                        <span class="text-xs font-semibold text-(--ros-text-primary) dark:text-slate-200">{{ sectionLabel(sec) }}</span>
                                    </div>

                                    <div class="flex items-center gap-1">
                                        <button
                                            type="button"
                                            :aria-label="t('studio.move_up')"
                                            :disabled="idx === 0"
                                            class="rounded-lg p-1 text-slate-500 hover:bg-slate-200 disabled:opacity-30 dark:hover:bg-slate-700"
                                            @click="moveSection(idx, -1)"
                                        >
                                            <ArrowUp class="h-3.5 w-3.5" />
                                        </button>
                                        <button
                                            type="button"
                                            :aria-label="t('studio.move_down')"
                                            :disabled="idx === draftConfig.sections.length - 1"
                                            class="rounded-lg p-1 text-slate-500 hover:bg-slate-200 disabled:opacity-30 dark:hover:bg-slate-700"
                                            @click="moveSection(idx, 1)"
                                        >
                                            <ArrowDown class="h-3.5 w-3.5" />
                                        </button>
                                        <button
                                            type="button"
                                            :aria-label="t('studio.section_visible')"
                                            class="rounded-lg p-1 transition"
                                            :class="sec.visible ? 'text-emerald-600 hover:bg-emerald-500/10' : 'text-slate-400 hover:bg-slate-200'"
                                            @click="sec.visible = !sec.visible"
                                        >
                                            <Eye v-if="sec.visible" class="h-4 w-4" />
                                            <EyeOff v-else class="h-4 w-4" />
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="space-y-3 border-t border-(--ros-border) pt-4 dark:border-slate-800">
                                <label class="inline-flex cursor-pointer items-center gap-2 rounded-xl border border-(--ros-border) px-3.5 py-2 text-xs font-semibold text-(--ros-text-primary) hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200">
                                    <Upload class="h-3.5 w-3.5 text-(--ros-primary)" />
                                    {{ uploadingBanner ? t('studio.saving') : t('studio.banner_upload') }}
                                    <input type="file" accept="image/png,image/jpeg,image/webp" class="hidden" @change="onBannerFileChange" />
                                </label>

                                <div v-if="draftConfig.branding" class="space-y-2">
                                    <p class="text-[11px] font-semibold text-(--ros-text-secondary)">{{ t('studio.banner_title_label') }}</p>
                                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                        <input v-model="draftConfig.branding.banner_title!.en" placeholder="EN" class="rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                        <input v-model="draftConfig.branding.banner_title!.fr" placeholder="FR" class="rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                        <input v-model="draftConfig.branding.banner_title!.ar" dir="rtl" placeholder="AR" class="rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                    </div>
                                    <p class="text-[11px] font-semibold text-(--ros-text-secondary)">{{ t('studio.banner_subtitle_label') }}</p>
                                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                        <input v-model="draftConfig.branding.banner_subtitle!.en" placeholder="EN" class="rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                        <input v-model="draftConfig.branding.banner_subtitle!.fr" placeholder="FR" class="rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                        <input v-model="draftConfig.branding.banner_subtitle!.ar" dir="rtl" placeholder="AR" class="rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                    </div>
                                </div>
                            </div>
                        </template>

                        <!-- TAB 3: MENU ITEMS ORDERING & VISIBILITY -->
                        <template v-else-if="activeTab === 'catalog'">
                            <div class="flex items-center justify-between gap-2">
                                <p class="text-xs text-(--ros-text-secondary)">{{ t('studio.catalog_hint') }}</p>
                                <button
                                    type="button"
                                    class="shrink-0 rounded-xl bg-(--ros-primary) px-3 py-1.5 text-xs font-semibold text-white hover:bg-(--ros-primary-hover)"
                                    @click="saveCatalogOrder"
                                >
                                    {{ t('studio.save_order') }}
                                </button>
                            </div>

                            <div>
                                <p class="mb-2 text-xs font-bold uppercase tracking-wider text-(--ros-text-secondary)">
                                    {{ t('studio.categories_order') }}
                                </p>
                                <div class="space-y-1.5">
                                    <div
                                        v-for="(mc, idx) in menuCategories"
                                        :key="mc.id"
                                        draggable="true"
                                        class="flex items-center justify-between rounded-xl border border-(--ros-border) px-3 py-2 text-xs dark:border-slate-800"
                                        @dragstart="dragCategoryIdx = idx"
                                        @dragover.prevent
                                        @drop="onCategoryDrop(idx)"
                                    >
                                        <div class="flex items-center gap-2">
                                            <GripVertical class="h-3.5 w-3.5 cursor-grab text-slate-400" />
                                            <span class="font-semibold">{{ mc.category?.name?.[previewLocale] || mc.category?.name?.en || mc.category_id }}</span>
                                        </div>
                                        <div class="flex items-center gap-1">
                                            <button type="button" :disabled="idx === 0" class="p-1 text-slate-400 disabled:opacity-30" @click="moveCategory(idx, -1)">
                                                <ArrowUp class="h-3.5 w-3.5" />
                                            </button>
                                            <button type="button" :disabled="idx === menuCategories.length - 1" class="p-1 text-slate-400 disabled:opacity-30" @click="moveCategory(idx, 1)">
                                                <ArrowDown class="h-3.5 w-3.5" />
                                            </button>
                                            <button
                                                type="button"
                                                class="rounded-lg p-1"
                                                :class="mc.is_visible ? 'text-emerald-600' : 'text-slate-400'"
                                                @click="mc.is_visible = !mc.is_visible"
                                            >
                                                <Eye v-if="mc.is_visible" class="h-3.5 w-3.5" />
                                                <EyeOff v-else class="h-3.5 w-3.5" />
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div>
                                <p class="mb-2 text-xs font-bold uppercase tracking-wider text-(--ros-text-secondary)">
                                    {{ t('studio.products_order') }}
                                </p>
                                <div class="space-y-1.5">
                                    <div
                                        v-for="(mp, idx) in menuProducts"
                                        :key="mp.id"
                                        draggable="true"
                                        class="flex items-center justify-between rounded-xl border border-(--ros-border) px-3 py-2 text-xs dark:border-slate-800"
                                        @dragstart="dragProductIdx = idx"
                                        @dragover.prevent
                                        @drop="onProductDrop(idx)"
                                    >
                                        <div class="flex min-w-0 items-center gap-2">
                                            <GripVertical class="h-3.5 w-3.5 shrink-0 cursor-grab text-slate-400" />
                                            <span class="truncate font-semibold">{{ mp.product?.name?.[previewLocale] || mp.product?.name?.en || mp.product_id }}</span>
                                        </div>
                                        <div class="flex shrink-0 items-center gap-1">
                                            <button type="button" :disabled="idx === 0" class="p-1 text-slate-400 disabled:opacity-30" @click="moveProduct(idx, -1)">
                                                <ArrowUp class="h-3.5 w-3.5" />
                                            </button>
                                            <button type="button" :disabled="idx === menuProducts.length - 1" class="p-1 text-slate-400 disabled:opacity-30" @click="moveProduct(idx, 1)">
                                                <ArrowDown class="h-3.5 w-3.5" />
                                            </button>
                                            <button
                                                type="button"
                                                :aria-label="t('studio.featured_badge')"
                                                class="rounded-lg p-1"
                                                :class="mp.is_featured ? 'text-amber-500' : 'text-slate-400'"
                                                @click="mp.is_featured = !mp.is_featured"
                                            >
                                                <Star class="h-3.5 w-3.5" />
                                            </button>
                                            <button
                                                type="button"
                                                :aria-label="t('studio.visible_in_menu')"
                                                class="rounded-lg p-1"
                                                :class="mp.is_visible ? 'text-emerald-600' : 'text-slate-400'"
                                                @click="mp.is_visible = !mp.is_visible"
                                            >
                                                <Eye v-if="mp.is_visible" class="h-3.5 w-3.5" />
                                                <EyeOff v-else class="h-3.5 w-3.5" />
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <!-- TAB 4: SEO & SCHEDULE -->
                        <template v-else-if="activeTab === 'seo'">
                            <div class="space-y-3">
                                <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold text-(--ros-text-secondary)">{{ t('studio.menu_name_en') }}</label>
                                        <input v-model="metaForm.name_en" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold text-(--ros-text-secondary)">{{ t('studio.menu_name_fr') }}</label>
                                        <input v-model="metaForm.name_fr" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold text-(--ros-text-secondary)">{{ t('studio.menu_name_ar') }}</label>
                                        <input v-model="metaForm.name_ar" dir="rtl" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 gap-3">
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold text-(--ros-text-secondary)">{{ t('studio.display_mode') }}</label>
                                        <select v-model="metaForm.display_mode" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800">
                                            <option value="standard">{{ t('studio.display_standard') }}</option>
                                            <option value="tv_signage">{{ t('studio.display_tv') }}</option>
                                            <option value="kiosk">{{ t('studio.display_kiosk') }}</option>
                                        </select>
                                    </div>
                                    <div>
                                        <label class="mb-1 block text-[11px] font-semibold text-(--ros-text-secondary)">{{ t('studio.default_locale') }}</label>
                                        <select v-model="metaForm.default_locale" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800">
                                            <option value="en">EN</option>
                                            <option value="fr">FR</option>
                                            <option value="ar">AR</option>
                                        </select>
                                    </div>
                                </div>

                                <p class="pt-2 text-[11px] font-bold uppercase tracking-wider text-(--ros-text-secondary)">{{ t('studio.seo_title_label') }}</p>
                                <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                                    <input v-model="metaForm.seo_title_en" placeholder="EN" class="rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                    <input v-model="metaForm.seo_title_fr" placeholder="FR" class="rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                    <input v-model="metaForm.seo_title_ar" dir="rtl" placeholder="AR" class="rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                </div>

                                <p class="text-[11px] font-bold uppercase tracking-wider text-(--ros-text-secondary)">{{ t('studio.seo_desc_label') }}</p>
                                <div class="space-y-2">
                                    <input v-model="metaForm.seo_desc_en" placeholder="EN" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                    <input v-model="metaForm.seo_desc_fr" placeholder="FR" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                    <input v-model="metaForm.seo_desc_ar" dir="rtl" placeholder="AR" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                </div>

                                <div class="border-t border-(--ros-border) pt-3 dark:border-slate-800">
                                    <label class="flex items-center gap-2 text-xs font-semibold text-(--ros-text-primary) dark:text-slate-200">
                                        <input v-model="metaForm.schedule_enabled" type="checkbox" class="rounded" />
                                        {{ t('studio.schedule_enabled') }}
                                    </label>
                                    <div v-if="metaForm.schedule_enabled" class="mt-3 space-y-3">
                                        <div class="flex flex-wrap gap-1.5">
                                            <button
                                                v-for="d in DAYS"
                                                :key="d"
                                                type="button"
                                                class="rounded-lg border px-2.5 py-1 text-[11px] font-semibold"
                                                :class="
                                                    metaForm.schedule_days.includes(d)
                                                        ? 'border-(--ros-primary) bg-(--ros-primary) text-white'
                                                        : 'border-(--ros-border) text-(--ros-text-secondary)'
                                                "
                                                @click="toggleDay(d)"
                                            >
                                                {{ t(`studio.day_${d.slice(0, 3)}`) }}
                                            </button>
                                        </div>
                                        <div class="grid grid-cols-2 gap-3">
                                            <div>
                                                <label class="mb-1 block text-[11px] font-semibold">{{ t('studio.schedule_start') }}</label>
                                                <input v-model="metaForm.schedule_start" type="time" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                            </div>
                                            <div>
                                                <label class="mb-1 block text-[11px] font-semibold">{{ t('studio.schedule_end') }}</label>
                                                <input v-model="metaForm.schedule_end" type="time" class="w-full rounded-xl border border-(--ros-border) px-2.5 py-1.5 text-xs dark:border-slate-700 dark:bg-slate-800" />
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <!-- TAB 5: VERSION HISTORY -->
                        <template v-else>
                            <div v-if="!menu.versions || menu.versions.length === 0" class="py-8 text-center text-xs text-(--ros-text-secondary)">
                                {{ t('studio.versions_empty') }}
                            </div>
                            <div v-else class="space-y-2.5">
                                <div
                                    v-for="ver in menu.versions"
                                    :key="ver.id"
                                    class="flex items-center justify-between gap-2 rounded-xl border border-(--ros-border) p-3 dark:border-slate-800"
                                >
                                    <div class="min-w-0">
                                        <div class="flex items-center gap-2">
                                            <span class="text-xs font-bold">{{ t('studio.version_prefix') }} #{{ ver.version_number }}</span>
                                            <span
                                                class="rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                                :class="ver.is_published ? 'bg-emerald-500/10 text-emerald-600' : 'bg-slate-500/10 text-slate-500'"
                                            >
                                                {{ ver.is_published ? t('studio.published_tag') : t('studio.draft_tag') }}
                                            </span>
                                        </div>
                                        <p class="truncate text-[11px] text-(--ros-text-secondary)">
                                            {{ ver.change_summary || 'Menu Studio snapshot' }}
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        class="inline-flex shrink-0 items-center gap-1 rounded-lg border border-(--ros-border) px-2.5 py-1.5 text-[11px] font-semibold hover:bg-slate-100 dark:border-slate-700 dark:hover:bg-slate-800"
                                        @click="restoreVersion(ver.id)"
                                    >
                                        <RotateCcw class="h-3 w-3" />
                                        {{ t('studio.restore_version') }}
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- RIGHT LIVE PREVIEW CANVAS -->
                <div class="xl:col-span-7 flex flex-col rounded-2xl border border-(--ros-border) bg-slate-100/80 dark:border-slate-800 dark:bg-slate-950">
                    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-(--ros-border) bg-white px-4 py-2.5 rounded-t-2xl dark:border-slate-800 dark:bg-slate-900">
                        <div class="flex items-center gap-2 text-xs font-bold text-(--ros-text-primary) dark:text-white">
                            <Sparkles class="h-4 w-4 text-(--ros-primary)" />
                            {{ t('studio.live_preview') }}
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <div class="inline-flex rounded-xl border border-(--ros-border) p-0.5 dark:border-slate-700">
                                <button
                                    v-for="dev in [
                                        { id: 'mobile', icon: Smartphone, title: t('studio.preview_mobile') },
                                        { id: 'tablet', icon: Tablet, title: t('studio.preview_tablet') },
                                        { id: 'desktop', icon: Monitor, title: t('studio.preview_desktop') },
                                        { id: 'tv', icon: Tv, title: t('studio.preview_tv') },
                                    ]"
                                    :key="dev.id"
                                    type="button"
                                    :title="dev.title"
                                    :aria-label="dev.title"
                                    class="rounded-lg p-1.5 transition"
                                    :class="
                                        previewDevice === dev.id
                                            ? 'bg-(--ros-primary) text-white'
                                            : 'text-(--ros-text-secondary) hover:text-(--ros-text-primary)'
                                    "
                                    @click="previewDevice = dev.id as any"
                                >
                                    <component :is="dev.icon" class="h-4 w-4" />
                                </button>
                            </div>

                            <div class="inline-flex rounded-xl border border-(--ros-border) p-0.5 dark:border-slate-700">
                                <button
                                    v-for="lang in (['en', 'fr', 'ar'] as LocaleCode[])"
                                    :key="lang"
                                    type="button"
                                    class="rounded-lg px-2 py-1 text-[11px] font-bold uppercase transition"
                                    :class="
                                        previewLocale === lang
                                            ? 'bg-(--ros-text-primary) text-white dark:bg-(--ros-primary)'
                                            : 'text-(--ros-text-secondary)'
                                    "
                                    @click="previewLocale = lang"
                                >
                                    {{ lang }}
                                </button>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-1 justify-center overflow-auto p-4">
                        <div
                            class="overflow-hidden rounded-2xl border border-(--ros-border) shadow-lg transition-all duration-200 dark:border-slate-800"
                            :class="previewFrameClass"
                        >
                            <MenuRenderer
                                :restaurant="previewRestaurant"
                                :menu-name="{ en: metaForm.name_en, fr: metaForm.name_fr, ar: metaForm.name_ar }"
                                :config="draftConfig"
                                :categories="liveCategories"
                                :locale="previewLocale"
                                :preview-device="previewDevice"
                            />
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </RestaurantLayout>
</template>
