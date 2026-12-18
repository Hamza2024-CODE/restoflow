<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';
import gsap from 'gsap';
import { useI18n } from 'vue-i18n';
import {
    AlertCircle,
    Box,
    Camera,
    CheckCircle2,
    ChefHat,
    Clock,
    ExternalLink,
    Flame,
    Globe,
    Instagram,
    MapPin,
    Minus,
    Phone,
    Plus,
    Search,
    Share2,
    ShoppingBag,
    Sparkles,
    UtensilsCrossed,
    X,
    XCircle,
} from 'lucide-vue-next';
import Dish3DViewer from '@/components/menu/Dish3DViewer.vue';
import type {
    CartSelectionPayload,
    LocaleCode,
    LocalizedText,
    MenuSectionConfig,
    MenuStudioConfig,
    PublicMenuCategory,
    PublicMenuProduct,
} from '@/types';

const props = withDefaults(
    defineProps<{
        restaurant: {
            slug: string;
            name: string;
            translations?: Record<string, { name?: string; description?: string }> | null;
            logo_path?: string | null;
            cover_path?: string | null;
            city?: string | null;
            address_line?: string | null;
            phone?: string | null;
            secondary_phone?: string | null;
            website?: string | null;
            currency_code: string;
            currency_minor_unit: number;
            default_locale: LocaleCode;
            opening_hours?: Record<string, any> | null;
            metadata?: {
                cuisine_type?: string | null;
                instagram_url?: string | null;
                facebook_url?: string | null;
                maps_url?: string | null;
            } | null;
        };
        menuName: LocalizedText;
        config: MenuStudioConfig;
        categories: PublicMenuCategory[];
        locale: LocaleCode;
        previewDevice?: 'mobile' | 'tablet' | 'desktop' | 'tv';
        availableMenus?: Array<{ slug: string; name: LocalizedText; display_mode: string }>;
        activeMenuSlug?: string;
        orderable?: boolean;
    }>(),
    {
        previewDevice: undefined,
        availableMenus: () => [],
        activeMenuSlug: '',
        orderable: false,
    }
);

const emit = defineEmits<{
    (e: 'switch-menu', slug: string): void;
    (e: 'add-to-cart', payload: CartSelectionPayload): void;
}>();

const { t } = useI18n();
const rootRef = ref<HTMLElement | null>(null);
const searchQuery = ref('');
const activeCategoryId = ref<number | 'all'>('all');
const selectedProduct = ref<PublicMenuProduct | null>(null);
const modalViewMode = ref<'3d' | 'photo'>('photo');
const selectedVariationId = ref<number | null>(null);
const selectedExtraQty = ref<Record<number, number>>({});
const modalQuantity = ref(1);
const modalNotes = ref('');

const isRtl = computed(() => props.locale === 'ar');

const fontFamilyBody = computed(() => {
    const f = props.locale === 'ar'
        ? props.config.typography.arabic_font || 'Cairo'
        : props.config.typography.body_font || 'Plus Jakarta Sans';
    return `'${f}', 'Cairo', ui-sans-serif, system-ui, sans-serif`;
});

const fontFamilyHeading = computed(() => {
    const f = props.locale === 'ar'
        ? props.config.typography.arabic_font || 'Cairo'
        : props.config.typography.heading_font || 'Playfair Display';
    return `'${f}', 'Cairo', Georgia, serif`;
});

const rootStyles = computed(() => ({
    backgroundColor: props.config.palette.background,
    color: props.config.palette.text,
    fontFamily: fontFamilyBody.value,
    '--menu-bg': props.config.palette.background,
    '--menu-surface': props.config.palette.surface,
    '--menu-primary': props.config.palette.primary,
    '--menu-accent': props.config.palette.accent,
    '--menu-text': props.config.palette.text,
    '--menu-muted': props.config.palette.muted,
}));

const radiusClass = computed(() => {
    const style = props.config.layout.button_style ?? 'rounded';
    if (style === 'pill') return 'rounded-full';
    if (style === 'sharp') return 'rounded-sm';
    return 'rounded-xl';
});

const cardRadiusClass = computed(() => {
    const style = props.config.layout.button_style ?? 'rounded';
    if (style === 'sharp') return 'rounded-md';
    return 'rounded-2xl';
});

function pickLocalized(map: LocalizedText | null | undefined, fallback = ''): string {
    if (!map) return fallback;
    return map[props.locale] || map.en || map.fr || map.ar || fallback;
}

function restaurantDisplayName(): string {
    return props.restaurant.translations?.[props.locale]?.name || props.restaurant.name;
}

function safeAssetUrl(path: string | null | undefined): string | null {
    if (!path || typeof path !== 'string') return null;
    const trimmed = path.trim();
    if (!trimmed || trimmed.includes('..') || /^(javascript|data):/i.test(trimmed)) return null;
    if (trimmed.startsWith('http://') || trimmed.startsWith('https://') || trimmed.startsWith('/')) {
        return trimmed;
    }
    return `/storage/${trimmed.replace(/^\/+/, '')}`;
}

function formatPrice(minor: number): string {
    const divisor = Math.pow(10, props.restaurant.currency_minor_unit ?? 2);
    const major = minor / divisor;
    const localeTag = props.locale === 'ar' ? 'ar-DZ' : props.locale === 'fr' ? 'fr-FR' : 'en-US';
    try {
        return new Intl.NumberFormat(localeTag, {
            style: 'currency',
            currency: props.restaurant.currency_code || 'DZD',
            minimumFractionDigits: props.restaurant.currency_minor_unit ?? 2,
            maximumFractionDigits: props.restaurant.currency_minor_unit ?? 2,
        }).format(major);
    } catch {
        return `${major.toFixed(props.restaurant.currency_minor_unit ?? 2)} ${props.restaurant.currency_code || 'DZD'}`;
    }
}

const filteredCategories = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();

    return props.categories
        .filter((cat) => activeCategoryId.value === 'all' || cat.id === activeCategoryId.value)
        .map((cat) => {
            if (!q) return cat;
            const catMatches = pickLocalized(cat.name).toLowerCase().includes(q);
            const matchedProducts = cat.products.filter((prod) => {
                const nameHit = pickLocalized(prod.name).toLowerCase().includes(q);
                const descHit = pickLocalized(prod.description).toLowerCase().includes(q);
                return catMatches || nameHit || descHit;
            });
            return { ...cat, products: matchedProducts };
        })
        .filter((cat) => cat.products.length > 0);
});

const featuredProducts = computed(() => {
    const items: PublicMenuProduct[] = [];
    for (const cat of props.categories) {
        for (const p of cat.products) {
            if (p.is_featured) {
                items.push(p);
            }
        }
    }
    return items.slice(0, 6);
});

const gridClass = computed(() => {
    const cols = Math.min(4, Math.max(1, Number(props.config.layout.columns_desktop) || 2));
    const tvCols = Math.min(4, Math.max(2, Number(props.config.layout.columns_tv) || 3));

    if (props.previewDevice === 'mobile') return 'grid grid-cols-1 gap-4';
    if (props.previewDevice === 'tablet') return 'grid grid-cols-2 gap-4';
    if (props.previewDevice === 'tv') {
        return {
            2: 'grid grid-cols-2 gap-6',
            3: 'grid grid-cols-3 gap-6',
            4: 'grid grid-cols-4 gap-6',
        }[tvCols] || 'grid grid-cols-3 gap-6';
    }
    if (props.previewDevice === 'desktop') {
        return {
            1: 'grid grid-cols-1 gap-5',
            2: 'grid grid-cols-2 gap-5',
            3: 'grid grid-cols-3 gap-5',
            4: 'grid grid-cols-4 gap-5',
        }[cols] || 'grid grid-cols-2 gap-5';
    }

    const desktopMap: Record<number, string> = {
        1: 'lg:grid-cols-1',
        2: 'lg:grid-cols-2',
        3: 'lg:grid-cols-3',
        4: 'lg:grid-cols-4',
    };
    const tvMap: Record<number, string> = {
        2: '2xl:grid-cols-2',
        3: '2xl:grid-cols-3',
        4: '2xl:grid-cols-4',
    };
    return `grid grid-cols-1 md:grid-cols-2 ${desktopMap[cols] || 'lg:grid-cols-2'} ${tvMap[tvCols] || '2xl:grid-cols-3'} gap-4 lg:gap-5`;
});

const visibleSections = computed<MenuSectionConfig[]>(() =>
    (props.config.sections || []).filter((s) => s.visible !== false)
);

const useSidebarNav = computed(
    () =>
        props.config.layout.category_style === 'sidebar_list' &&
        props.previewDevice !== 'mobile' &&
        visibleSections.value.some((s) => s.type === 'category_nav')
);

const bannerUrl = computed(
    () => safeAssetUrl(props.config.branding?.banner_image_path) || safeAssetUrl(props.restaurant.cover_path)
);

const logoUrl = computed(() => safeAssetUrl(props.restaurant.logo_path));

const weekdaysOrder = ['sunday', 'monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday'] as const;
const todayKey = computed(() => weekdaysOrder[new Date().getDay()] || 'monday');
const todaySchedule = computed(() => props.restaurant.opening_hours?.[todayKey.value] || null);
const showHoursPanel = ref(false);

function openProduct(prod: PublicMenuProduct): void {
    selectedProduct.value = prod;
    modalViewMode.value = prod.model_3d_path ? '3d' : 'photo';
    const defVar = prod.variations.find((v) => v.is_default) || prod.variations[0] || null;
    selectedVariationId.value = defVar ? defVar.id : null;
    selectedExtraQty.value = {};
    modalQuantity.value = 1;
    modalNotes.value = '';
}

function setExtraQty(extraId: number, delta: number, maxQty: number): void {
    const current = selectedExtraQty.value[extraId] ?? 0;
    const next = Math.max(0, Math.min(maxQty || 10, current + delta));
    selectedExtraQty.value = { ...selectedExtraQty.value, [extraId]: next };
}

const activeProductPriceMinor = computed(() => {
    const p = selectedProduct.value;
    if (!p) return 0;
    const v = p.variations.find((item) => item.id === selectedVariationId.value);
    if (!v) return p.base_price_minor;
    if (v.pricing_mode === 'override' && v.price_minor !== null) return v.price_minor;
    return Math.max(0, p.base_price_minor + (v.price_delta_minor ?? 0));
});

const activeExtrasMinor = computed(() => {
    const p = selectedProduct.value;
    if (!p) return 0;
    return p.extras.reduce((sum, extra) => sum + extra.price_minor * (selectedExtraQty.value[extra.id] ?? 0), 0);
});

const activeModalTotalMinor = computed(() => (activeProductPriceMinor.value + activeExtrasMinor.value) * modalQuantity.value);

function handleQuickAdd(prod: PublicMenuProduct): void {
    if (!props.orderable || !prod.is_available) return;
    if (prod.variations.length > 0 || prod.extras.length > 0) {
        openProduct(prod);
        return;
    }
    emit('add-to-cart', {
        product: prod,
        variation: null,
        extras: [],
        quantity: 1,
        notes: '',
        unitPriceMinor: prod.base_price_minor,
        extrasUnitMinor: 0,
    });
}

function confirmModalAdd(): void {
    const p = selectedProduct.value;
    if (!p || !p.is_available) return;
    const variation = p.variations.find((v) => v.id === selectedVariationId.value) || null;
    const extras = p.extras
        .map((extra) => ({ extra, quantity: selectedExtraQty.value[extra.id] ?? 0 }))
        .filter((e) => e.quantity > 0);

    emit('add-to-cart', {
        product: p,
        variation,
        extras,
        quantity: modalQuantity.value,
        notes: modalNotes.value.trim(),
        unitPriceMinor: activeProductPriceMinor.value,
        extrasUnitMinor: activeExtrasMinor.value,
    });
    selectedProduct.value = null;
}

function runAnimation(): void {
    const preset = props.config.animations?.preset ?? 'none';
    if (preset === 'none' || !rootRef.value) return;
    const cards = rootRef.value.querySelectorAll('[data-anim-card]');
    if (!cards.length) return;

    const duration = Math.min(0.6, Math.max(0.1, (props.config.animations.duration_ms || 280) / 1000));
    const fromProps: gsap.TweenVars =
        preset === 'slide_up'
            ? { opacity: 0, y: 14 }
            : preset === 'scale_in'
              ? { opacity: 0, scale: 0.96 }
              : { opacity: 0 };

    gsap.fromTo(
        cards,
        fromProps,
        {
            opacity: 1,
            y: 0,
            scale: 1,
            duration,
            stagger: 0.025,
            ease: 'power2.out',
            clearProps: 'transform,opacity',
        }
    );
}

watch(
    () => [props.config.animations.preset, props.config.animations.duration_ms],
    async () => {
        await nextTick();
        runAnimation();
    }
);
</script>

<template>
    <div
        ref="rootRef"
        :dir="isRtl ? 'rtl' : 'ltr'"
        :lang="locale"
        class="min-h-full w-full transition-colors duration-200"
        :style="rootStyles"
    >
        <div
            class="mx-auto w-full px-4 py-6 sm:px-6 lg:px-8"
            :class="previewDevice === 'tv' ? 'max-w-[1680px]' : 'max-w-7xl'"
        >
            <template v-for="section in visibleSections" :key="section.id">
                <!-- BRAND HEADER -->
                <header
                    v-if="section.type === 'header'"
                    class="mb-6 flex flex-col gap-4 border-b pb-5"
                    style="border-color: color-mix(in srgb, var(--menu-muted) 22%, transparent)"
                >
                    <div
                        class="flex flex-wrap items-center justify-between gap-4"
                        :class="config.branding?.logo_position === 'center' ? 'flex-col text-center' : ''"
                    >
                        <div class="flex items-center gap-3.5">
                            <div
                                v-if="config.layout.show_logo !== false && section.show_logo !== false"
                                class="flex h-12 w-12 shrink-0 items-center justify-center overflow-hidden rounded-xl border"
                                style="background-color: var(--menu-surface); border-color: color-mix(in srgb, var(--menu-muted) 22%, transparent)"
                            >
                                <img
                                    v-if="logoUrl"
                                    :src="logoUrl"
                                    :alt="restaurantDisplayName()"
                                    class="h-full w-full object-cover"
                                />
                                <UtensilsCrossed v-else class="h-5 w-5" style="color: var(--menu-primary)" :stroke-width="1.8" />
                            </div>
                            <div>
                                <h1
                                    class="text-2xl font-bold tracking-tight sm:text-3xl"
                                    :style="{ fontFamily: fontFamilyHeading }"
                                >
                                    {{ restaurantDisplayName() }}
                                </h1>
                                <p class="mt-0.5 flex flex-wrap items-center gap-2 text-xs font-medium" style="color: var(--menu-muted)">
                                    <span>{{ pickLocalized(menuName, 'Digital Menu') }}</span>
                                    <span v-if="restaurant.metadata?.cuisine_type" class="rounded-full px-2 py-0.5 text-[11px] font-semibold" style="background-color: color-mix(in srgb, var(--menu-primary) 12%, transparent); color: var(--menu-primary)">
                                        {{ restaurant.metadata.cuisine_type }}
                                    </span>
                                    <span v-if="restaurant.address_line || restaurant.city" class="inline-flex items-center gap-1">
                                        <MapPin class="h-3.5 w-3.5" /> {{ [restaurant.address_line, restaurant.city].filter(Boolean).join(', ') }}
                                    </span>
                                    <span v-if="todaySchedule" class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[11px] font-semibold" :class="todaySchedule.closed ? 'bg-red-500/10 text-red-600' : 'bg-emerald-500/10 text-emerald-700'">
                                        <Clock class="h-3 w-3" />
                                        <template v-if="todaySchedule.closed">{{ t('public_menu.closed_now') }}</template>
                                        <template v-else>{{ todaySchedule.open }} - {{ todaySchedule.close }}</template>
                                    </span>
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2">
                            <button
                                v-for="m in availableMenus"
                                :key="m.slug"
                                type="button"
                                class="border px-3 py-1.5 text-xs font-semibold transition"
                                :class="radiusClass"
                                :style="
                                    activeMenuSlug === m.slug
                                        ? { backgroundColor: 'var(--menu-primary)', color: '#FFFFFF', borderColor: 'var(--menu-primary)' }
                                        : { backgroundColor: 'var(--menu-surface)', color: 'var(--menu-text)', borderColor: 'color-mix(in srgb, var(--menu-muted) 28%, transparent)' }
                                "
                                @click="emit('switch-menu', m.slug)"
                            >
                                {{ pickLocalized(m.name, m.slug) }}
                            </button>
                        </div>
                    </div>

                    <div
                        v-if="config.layout.show_search !== false && section.show_search !== false"
                        class="relative max-w-xl"
                        :class="config.branding?.logo_position === 'center' ? 'mx-auto w-full' : 'w-full'"
                    >
                        <Search
                            class="pointer-events-none absolute top-1/2 h-4 w-4 -translate-y-1/2 start-3.5"
                            style="color: var(--menu-muted)"
                        />
                        <input
                            v-model="searchQuery"
                            type="search"
                            :aria-label="t('public_menu.search_placeholder')"
                            :placeholder="t('public_menu.search_placeholder')"
                            class="w-full border py-2.5 ps-10 pe-4 text-sm outline-none transition focus:ring-2"
                            :class="radiusClass"
                            style="background-color: var(--menu-surface); color: var(--menu-text); border-color: color-mix(in srgb, var(--menu-muted) 28%, transparent)"
                        />
                    </div>
                </header>

                <!-- HERO BANNER -->
                <section
                    v-else-if="section.type === 'banner'"
                    class="relative mb-7 overflow-hidden border p-6 sm:p-8"
                    :class="cardRadiusClass"
                    style="background-color: var(--menu-surface); border-color: color-mix(in srgb, var(--menu-muted) 20%, transparent)"
                >
                    <div class="grid items-center gap-6" :class="bannerUrl ? 'lg:grid-cols-12' : ''">
                        <div :class="bannerUrl ? 'lg:col-span-7' : ''">
                            <span
                                class="mb-2.5 inline-flex items-center gap-1.5 px-2.5 py-1 text-[11px] font-semibold tracking-wider uppercase"
                                :class="radiusClass"
                                style="background-color: color-mix(in srgb, var(--menu-accent) 16%, transparent); color: var(--menu-accent)"
                            >
                                <ChefHat class="h-3.5 w-3.5" />
                                {{ pickLocalized(menuName, restaurantDisplayName()) }}
                            </span>
                            <h2
                                class="text-2xl font-bold leading-tight sm:text-4xl"
                                :style="{ fontFamily: fontFamilyHeading }"
                            >
                                {{ pickLocalized(config.branding?.banner_title) || pickLocalized(section.title) || restaurantDisplayName() }}
                            </h2>
                            <p v-if="pickLocalized(section.subtitle)" class="mt-2 max-w-2xl text-sm sm:text-base" style="color: var(--menu-muted)">
                                {{ pickLocalized(section.subtitle) }}
                            </p>
                            <p
                                v-else
                                class="mt-2 max-w-2xl text-sm sm:text-base"
                                style="color: var(--menu-muted)"
                            >
                                {{
                                    pickLocalized(config.branding?.banner_subtitle) ||
                                        restaurant.translations?.[locale]?.description ||
                                        t('public_menu.promo_default_subtitle')
                                }}
                            </p>

                            <!-- Interactive Public Restaurant Contact, Hours & Social Action Bar -->
                            <div class="mt-4 flex flex-wrap items-center gap-2 text-xs">
                                <a
                                    v-if="restaurant.phone"
                                    :href="`tel:${restaurant.phone}`"
                                    class="inline-flex items-center gap-1.5 border px-3 py-1.5 font-semibold transition hover:opacity-85"
                                    :class="radiusClass"
                                    style="background-color: var(--menu-primary); color: #FFFFFF; border-color: var(--menu-primary)"
                                >
                                    <Phone class="h-3.5 w-3.5" />
                                    <span class="font-mono">{{ restaurant.phone }}</span>
                                </a>
                                <a
                                    v-if="restaurant.secondary_phone"
                                    :href="`tel:${restaurant.secondary_phone}`"
                                    class="inline-flex items-center gap-1.5 border px-3 py-1.5 font-semibold transition hover:opacity-85"
                                    :class="radiusClass"
                                    style="border-color: color-mix(in srgb, var(--menu-muted) 28%, transparent)"
                                >
                                    <Phone class="h-3.5 w-3.5" />
                                    <span class="font-mono">{{ restaurant.secondary_phone }}</span>
                                </a>
                                <a
                                    v-if="restaurant.metadata?.maps_url"
                                    :href="restaurant.metadata.maps_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1.5 border px-3 py-1.5 font-semibold transition hover:opacity-85"
                                    :class="radiusClass"
                                    style="border-color: color-mix(in srgb, var(--menu-muted) 28%, transparent)"
                                >
                                    <MapPin class="h-3.5 w-3.5" />
                                    <span>{{ t('public_menu.directions_cta') }}</span>
                                </a>
                                <a
                                    v-if="restaurant.metadata?.instagram_url"
                                    :href="restaurant.metadata.instagram_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1.5 border px-3 py-1.5 font-semibold transition hover:opacity-85"
                                    :class="radiusClass"
                                    style="border-color: color-mix(in srgb, var(--menu-muted) 28%, transparent)"
                                >
                                    <Instagram class="h-3.5 w-3.5" />
                                    <span>{{ t('public_menu.instagram_label') }}</span>
                                </a>
                                <a
                                    v-if="restaurant.metadata?.facebook_url"
                                    :href="restaurant.metadata.facebook_url"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    class="inline-flex items-center gap-1.5 border px-3 py-1.5 font-semibold transition hover:opacity-85"
                                    :class="radiusClass"
                                    style="border-color: color-mix(in srgb, var(--menu-muted) 28%, transparent)"
                                >
                                    <Share2 class="h-3.5 w-3.5" />
                                    <span>{{ t('public_menu.facebook_label') }}</span>
                                </a>
                                <button
                                    v-if="restaurant.opening_hours"
                                    type="button"
                                    class="inline-flex items-center gap-1.5 border px-3 py-1.5 font-semibold transition hover:opacity-85"
                                    :class="radiusClass"
                                    style="border-color: color-mix(in srgb, var(--menu-muted) 28%, transparent)"
                                    @click="showHoursPanel = !showHoursPanel"
                                >
                                    <Clock class="h-3.5 w-3.5" />
                                    <span>{{ t('public_menu.hours_title') }}</span>
                                </button>
                            </div>

                            <div
                                v-if="showHoursPanel && restaurant.opening_hours"
                                class="mt-3 grid grid-cols-2 gap-1.5 border p-3 text-[11px] sm:grid-cols-4"
                                :class="radiusClass"
                                style="border-color: color-mix(in srgb, var(--menu-muted) 22%, transparent); background-color: var(--menu-bg)"
                            >
                                <div v-for="dayKey in weekdaysOrder" :key="dayKey" class="flex items-center justify-between gap-1 rounded-lg px-2 py-1">
                                    <span class="font-semibold">{{ t(`rest.profile.days.${dayKey}`) }}</span>
                                    <span v-if="restaurant.opening_hours[dayKey]?.closed" class="text-red-500">{{ t('rest.profile.closed') }}</span>
                                    <span v-else class="font-mono opacity-80">{{ restaurant.opening_hours[dayKey]?.open }} - {{ restaurant.opening_hours[dayKey]?.close }}</span>
                                </div>
                            </div>
                        </div>
                        <div v-if="bannerUrl" class="overflow-hidden lg:col-span-5" :class="cardRadiusClass">
                            <img :src="bannerUrl" :alt="restaurantDisplayName()" class="h-44 w-full object-cover sm:h-56" />
                        </div>
                    </div>
                </section>

                <!-- FEATURED ROW -->
                <section v-else-if="section.type === 'featured_row' && featuredProducts.length > 0" class="mb-8">
                    <div class="mb-3.5 flex items-center gap-2">
                        <Sparkles class="h-4 w-4" style="color: var(--menu-accent)" />
                        <h2 class="text-lg font-bold tracking-tight" :style="{ fontFamily: fontFamilyHeading }">
                            {{ pickLocalized(section.title) || t('public_menu.featured_heading') }}
                        </h2>
                    </div>
                    <div class="grid grid-cols-1 gap-3.5 sm:grid-cols-2 lg:grid-cols-3">
                        <button
                            v-for="prod in featuredProducts"
                            :key="prod.uuid"
                            type="button"
                            data-anim-card
                            class="flex items-center gap-3.5 border p-3.5 text-start transition hover:shadow-md"
                            :class="cardRadiusClass"
                            style="background-color: var(--menu-surface); border-color: color-mix(in srgb, var(--menu-muted) 22%, transparent)"
                            @click="openProduct(prod)"
                        >
                            <img
                                v-if="prod.images[0] && config.layout.image_position !== 'hidden'"
                                :src="safeAssetUrl(prod.images[0].path) || ''"
                                :alt="pickLocalized(prod.name)"
                                class="h-16 w-16 shrink-0 rounded-xl object-cover"
                            />
                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <p class="truncate text-sm font-bold">{{ pickLocalized(prod.name) }}</p>
                                    <span
                                        v-if="prod.model_3d_path"
                                        class="inline-flex shrink-0 items-center gap-1 rounded-full bg-teal-500/15 px-2 py-0.5 text-[10px] font-bold text-teal-600"
                                    >
                                        <Box class="h-3 w-3" /> {{ t('dish3d.badge_3d') }}
                                    </span>
                                </div>
                                <p
                                    v-if="config.layout.show_prices !== false"
                                    class="mt-1 text-sm font-bold"
                                    style="color: var(--menu-primary)"
                                >
                                    {{ formatPrice(prod.base_price_minor) }}
                                </p>
                            </div>
                        </button>
                    </div>
                </section>

                <!-- CATEGORY NAV (PILLS OR TABS; SIDEBAR RENDERS WITH PRODUCT GRID BELOW) -->
                <nav
                    v-else-if="section.type === 'category_nav' && !useSidebarNav"
                    aria-label="Menu categories"
                    class="sticky top-0 z-10 -mx-1 mb-6 flex gap-2 overflow-x-auto px-1 py-2.5 backdrop-blur-sm"
                    style="background-color: color-mix(in srgb, var(--menu-bg) 90%, transparent)"
                >
                    <button
                        type="button"
                        class="shrink-0 px-3.5 py-2 text-xs font-semibold transition"
                        :class="[
                            config.layout.category_style === 'tabs_underline' ? 'border-b-2 rounded-none' : `${radiusClass} border`,
                        ]"
                        :style="
                            activeCategoryId === 'all'
                                ? config.layout.category_style === 'tabs_underline'
                                    ? { borderColor: 'var(--menu-primary)', color: 'var(--menu-primary)' }
                                    : { backgroundColor: 'var(--menu-primary)', color: '#FFFFFF', borderColor: 'var(--menu-primary)' }
                                : config.layout.category_style === 'tabs_underline'
                                  ? { borderColor: 'transparent', color: 'var(--menu-muted)' }
                                  : { backgroundColor: 'var(--menu-surface)', color: 'var(--menu-text)', borderColor: 'color-mix(in srgb, var(--menu-muted) 25%, transparent)' }
                        "
                        @click="activeCategoryId = 'all'"
                    >
                        {{ t('public_menu.all_categories') }}
                    </button>

                    <button
                        v-for="cat in categories"
                        :key="cat.id"
                        type="button"
                        class="shrink-0 px-3.5 py-2 text-xs font-semibold transition"
                        :class="[
                            config.layout.category_style === 'tabs_underline' ? 'border-b-2 rounded-none' : `${radiusClass} border`,
                        ]"
                        :style="
                            activeCategoryId === cat.id
                                ? config.layout.category_style === 'tabs_underline'
                                    ? { borderColor: 'var(--menu-primary)', color: 'var(--menu-primary)' }
                                    : { backgroundColor: 'var(--menu-primary)', color: '#FFFFFF', borderColor: 'var(--menu-primary)' }
                                : config.layout.category_style === 'tabs_underline'
                                  ? { borderColor: 'transparent', color: 'var(--menu-muted)' }
                                  : { backgroundColor: 'var(--menu-surface)', color: 'var(--menu-text)', borderColor: 'color-mix(in srgb, var(--menu-muted) 25%, transparent)' }
                        "
                        @click="activeCategoryId = cat.id"
                    >
                        {{ pickLocalized(cat.name) }}
                    </button>
                </nav>

                <!-- PRODUCT GRID (WITH OPTIONAL SIDEBAR NAVIGATION) -->
                <main v-else-if="section.type === 'product_grid'" class="mb-8">
                    <div :class="useSidebarNav ? 'grid grid-cols-1 gap-6 md:grid-cols-12' : ''">
                        <aside v-if="useSidebarNav" class="md:col-span-3">
                            <div
                                class="sticky top-4 space-y-1 border p-3"
                                :class="cardRadiusClass"
                                style="background-color: var(--menu-surface); border-color: color-mix(in srgb, var(--menu-muted) 20%, transparent)"
                            >
                                <button
                                    type="button"
                                    class="flex w-full items-center justify-between px-3 py-2 text-xs font-semibold transition"
                                    :class="radiusClass"
                                    :style="
                                        activeCategoryId === 'all'
                                            ? { backgroundColor: 'var(--menu-primary)', color: '#FFFFFF' }
                                            : { color: 'var(--menu-text)' }
                                    "
                                    @click="activeCategoryId = 'all'"
                                >
                                    <span>{{ t('public_menu.all_categories') }}</span>
                                </button>
                                <button
                                    v-for="cat in categories"
                                    :key="cat.id"
                                    type="button"
                                    class="flex w-full items-center justify-between px-3 py-2 text-start text-xs font-semibold transition"
                                    :class="radiusClass"
                                    :style="
                                        activeCategoryId === cat.id
                                            ? { backgroundColor: 'var(--menu-primary)', color: '#FFFFFF' }
                                            : { color: 'var(--menu-text)' }
                                    "
                                    @click="activeCategoryId = cat.id"
                                >
                                    <span class="truncate">{{ pickLocalized(cat.name) }}</span>
                                    <span class="text-[11px] opacity-75">{{ cat.products.length }}</span>
                                </button>
                            </div>
                        </aside>

                        <div :class="useSidebarNav ? 'md:col-span-9 space-y-8' : 'space-y-8'">
                            <div
                                v-if="filteredCategories.length === 0"
                                class="border p-10 text-center"
                                :class="cardRadiusClass"
                                style="background-color: var(--menu-surface); border-color: color-mix(in srgb, var(--menu-muted) 22%, transparent)"
                            >
                                <UtensilsCrossed class="mx-auto h-8 w-8 opacity-60" style="color: var(--menu-muted)" />
                                <p class="mt-2 text-sm font-medium" style="color: var(--menu-muted)">
                                    {{ t('public_menu.no_items') }}
                                </p>
                            </div>

                            <section v-for="cat in filteredCategories" :key="cat.id" class="space-y-4">
                                <div class="flex items-baseline justify-between border-b pb-2" style="border-color: color-mix(in srgb, var(--menu-muted) 20%, transparent)">
                                    <div>
                                        <h2 class="text-xl font-bold tracking-tight" :style="{ fontFamily: fontFamilyHeading }">
                                            {{ pickLocalized(cat.name) }}
                                        </h2>
                                        <p v-if="pickLocalized(cat.description)" class="mt-0.5 text-xs" style="color: var(--menu-muted)">
                                            {{ pickLocalized(cat.description) }}
                                        </p>
                                    </div>
                                    <span class="text-xs font-medium" style="color: var(--menu-muted)">
                                        {{ cat.products.length }}
                                    </span>
                                </div>

                                <div :class="gridClass">
                                    <article
                                        v-for="prod in cat.products"
                                        :key="prod.uuid"
                                        data-anim-card
                                        class="group cursor-pointer overflow-hidden border transition"
                                        :class="[
                                            cardRadiusClass,
                                            config.layout.card_style === 'elevated_horizontal' ? 'shadow-sm hover:shadow-md' : '',
                                            config.layout.card_style === 'minimal_text' ? 'border-x-0 border-t-0 rounded-none pb-3' : '',
                                        ]"
                                        style="background-color: var(--menu-surface); border-color: color-mix(in srgb, var(--menu-muted) 22%, transparent)"
                                        @click="openProduct(prod)"
                                    >
                                        <div
                                            class="flex h-full"
                                            :class="{
                                                'flex-col': config.layout.image_position === 'top' || config.layout.card_style === 'clean_photo_card',
                                                'flex-row': config.layout.image_position === 'left' && config.layout.card_style !== 'clean_photo_card',
                                                'flex-row-reverse': config.layout.image_position === 'right' && config.layout.card_style !== 'clean_photo_card',
                                            }"
                                        >
                                            <div
                                                v-if="config.layout.image_position !== 'hidden' && prod.images[0]"
                                                class="shrink-0 overflow-hidden"
                                                :class="
                                                    config.layout.image_position === 'top' || config.layout.card_style === 'clean_photo_card'
                                                        ? 'h-44 w-full'
                                                        : 'h-full min-h-[116px] w-28 sm:w-32'
                                                "
                                            >
                                                <img
                                                    :src="safeAssetUrl(prod.images[0].path) || ''"
                                                    :alt="prod.images[0].alt_text || pickLocalized(prod.name)"
                                                    class="h-full w-full object-cover transition-transform duration-300 group-hover:scale-105"
                                                />
                                            </div>

                                            <div class="flex flex-1 flex-col justify-between p-4">
                                                <div>
                                                    <div class="flex items-start justify-between gap-2">
                                                        <h3 class="text-base font-bold leading-snug">
                                                            {{ pickLocalized(prod.name) }}
                                                        </h3>
                                                        <div class="flex shrink-0 items-center gap-1">
                                                            <span
                                                                v-if="prod.model_3d_path"
                                                                class="inline-flex items-center gap-1 rounded-full bg-teal-500/15 px-2 py-0.5 text-[10px] font-bold text-teal-600"
                                                            >
                                                                <Box class="h-3 w-3" /> {{ t('dish3d.badge_3d') }}
                                                            </span>
                                                            <span
                                                                v-if="prod.is_featured"
                                                                class="inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-semibold"
                                                                style="background-color: color-mix(in srgb, var(--menu-accent) 18%, transparent); color: var(--menu-accent)"
                                                            >
                                                                <Flame class="h-3 w-3" /> {{ t('studio.featured_badge') }}
                                                            </span>
                                                        </div>
                                                    </div>

                                                    <p
                                                        v-if="config.layout.show_descriptions !== false && pickLocalized(prod.description)"
                                                        class="mt-1.5 line-clamp-2 text-xs leading-relaxed"
                                                        style="color: var(--menu-muted)"
                                                    >
                                                        {{ pickLocalized(prod.description) }}
                                                    </p>
                                                </div>

                                                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 pt-2">
                                                    <div v-if="config.layout.show_prices !== false" class="flex items-baseline gap-2">
                                                        <span class="text-sm font-bold" style="color: var(--menu-primary)">
                                                            {{ formatPrice(prod.base_price_minor) }}
                                                        </span>
                                                        <span
                                                            v-if="prod.compare_at_price_minor && prod.compare_at_price_minor > prod.base_price_minor"
                                                            class="text-xs line-through opacity-70"
                                                            style="color: var(--menu-muted)"
                                                        >
                                                            {{ formatPrice(prod.compare_at_price_minor) }}
                                                        </span>
                                                    </div>

                                                    <div class="flex items-center gap-2 text-[11px] font-semibold">
                                                        <span
                                                            v-if="config.layout.show_prep_time !== false && prod.prep_time_minutes"
                                                            class="inline-flex items-center gap-1"
                                                            style="color: var(--menu-muted)"
                                                        >
                                                            <Clock class="h-3.5 w-3.5" /> {{ prod.prep_time_minutes }} {{ t('public_menu.prep_minutes') }}
                                                        </span>
                                                        <span
                                                            v-if="!prod.is_available"
                                                            class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-red-600 bg-red-500/10"
                                                        >
                                                            <XCircle class="h-3 w-3" /> {{ t('public_menu.unavailable') }}
                                                        </span>
                                                        <button
                                                            v-else-if="orderable"
                                                            type="button"
                                                            :aria-label="t('ordering.add_to_cart')"
                                                            class="inline-flex items-center gap-1 px-2.5 py-1.5 text-xs font-semibold text-white transition"
                                                            :class="radiusClass"
                                                            style="background-color: var(--menu-primary)"
                                                            @click.stop="handleQuickAdd(prod)"
                                                        >
                                                            <Plus class="h-3.5 w-3.5" />
                                                            <span>{{ t('ordering.add_to_cart') }}</span>
                                                        </button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    </article>
                                </div>
                            </section>
                        </div>
                    </div>
                </main>

                <!-- PROMO CALLOUT -->
                <section
                    v-else-if="section.type === 'promo_block'"
                    class="mb-8 border-s-4 border p-5 sm:p-6"
                    :class="cardRadiusClass"
                    style="background-color: var(--menu-surface); border-color: color-mix(in srgb, var(--menu-muted) 22%, transparent); border-inline-start-color: var(--menu-accent)"
                >
                    <h3 class="text-lg font-bold" :style="{ fontFamily: fontFamilyHeading }">
                        {{ pickLocalized(section.title) || t('public_menu.promo_default_title') }}
                    </h3>
                    <p class="mt-1 text-sm" style="color: var(--menu-muted)">
                        {{ pickLocalized(section.subtitle) || t('public_menu.promo_default_subtitle') }}
                    </p>
                </section>

                <!-- FOOTER -->
                <footer
                    v-else-if="section.type === 'footer'"
                    class="mt-10 border-t pt-6 text-xs"
                    style="border-color: color-mix(in srgb, var(--menu-muted) 22%, transparent); color: var(--menu-muted)"
                >
                    <div class="flex flex-wrap items-center justify-between gap-4">
                        <div class="space-y-1.5">
                            <p class="font-semibold" style="color: var(--menu-text)">{{ restaurantDisplayName() }}</p>
                            <div class="flex flex-wrap items-center gap-3">
                                <span v-if="restaurant.address_line || restaurant.city" class="inline-flex items-center gap-1.5">
                                    <MapPin class="h-3.5 w-3.5" /> {{ [restaurant.address_line, restaurant.city].filter(Boolean).join(', ') }}
                                </span>
                                <a v-if="restaurant.phone" :href="`tel:${restaurant.phone}`" class="inline-flex items-center gap-1.5 hover:underline">
                                    <Phone class="h-3.5 w-3.5" /> {{ restaurant.phone }}
                                </a>
                                <a v-if="restaurant.secondary_phone" :href="`tel:${restaurant.secondary_phone}`" class="inline-flex items-center gap-1.5 hover:underline">
                                    <Phone class="h-3.5 w-3.5" /> {{ restaurant.secondary_phone }}
                                </a>
                                <a v-if="restaurant.website" :href="restaurant.website" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 hover:underline">
                                    <Globe class="h-3.5 w-3.5" /> {{ t('rest.profile.website_url') }}
                                </a>
                                <a v-if="restaurant.metadata?.maps_url" :href="restaurant.metadata.maps_url" target="_blank" rel="noopener noreferrer" class="inline-flex items-center gap-1.5 hover:underline">
                                    <ExternalLink class="h-3.5 w-3.5" /> {{ t('public_menu.directions_cta') }}
                                </a>
                            </div>
                        </div>
                        <p class="inline-flex items-center gap-1.5 font-medium">
                            <UtensilsCrossed class="h-3.5 w-3.5" style="color: var(--menu-primary)" />
                            {{ t('public_menu.powered_by') }}
                        </p>
                    </div>
                </footer>
            </template>
        </div>

        <!-- PRODUCT DETAIL MODAL -->
        <div
            v-if="selectedProduct"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs"
            role="dialog"
            aria-modal="true"
            @click.self="selectedProduct = null"
        >
            <div
                class="max-h-[90vh] w-full max-w-lg overflow-y-auto border p-6 shadow-2xl"
                :class="cardRadiusClass"
                style="background-color: var(--menu-surface); color: var(--menu-text); border-color: color-mix(in srgb, var(--menu-muted) 25%, transparent)"
            >
                <div class="flex items-start justify-between gap-3">
                    <h3 class="text-xl font-bold" :style="{ fontFamily: fontFamilyHeading }">
                        {{ pickLocalized(selectedProduct.name) }}
                    </h3>
                    <button
                        type="button"
                        :aria-label="t('public_menu.close')"
                        class="rounded-lg p-1.5 transition hover:opacity-75"
                        style="color: var(--menu-muted)"
                        @click="selectedProduct = null"
                    >
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <div
                    v-if="selectedProduct.model_3d_path || selectedProduct.images[0]"
                    class="mt-4 flex flex-wrap items-center gap-2"
                >
                    <button
                        type="button"
                        data-view-3d-toggle
                        class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-semibold transition"
                        :style="
                            modalViewMode === '3d'
                                ? { backgroundColor: 'var(--menu-primary)', color: '#ffffff' }
                                : { backgroundColor: 'color-mix(in srgb, var(--menu-muted) 12%, transparent)', color: 'var(--menu-text)' }
                        "
                        @click="modalViewMode = '3d'"
                    >
                        <Box class="h-3.5 w-3.5" />
                        <span>{{ t('dish3d.view_3d') }}</span>
                    </button>
                    <button
                        v-if="selectedProduct.images[0]"
                        type="button"
                        data-view-photo-toggle
                        class="inline-flex items-center gap-1.5 rounded-xl px-3 py-1.5 text-xs font-semibold transition"
                        :style="
                            modalViewMode === 'photo'
                                ? { backgroundColor: 'var(--menu-primary)', color: '#ffffff' }
                                : { backgroundColor: 'color-mix(in srgb, var(--menu-muted) 12%, transparent)', color: 'var(--menu-text)' }
                        "
                        @click="modalViewMode = 'photo'"
                    >
                        <Camera class="h-3.5 w-3.5" />
                        <span>{{ t('dish3d.view_photo') }}</span>
                    </button>
                </div>

                <Dish3DViewer
                    v-if="modalViewMode === '3d'"
                    class="mt-3"
                    :model-url="selectedProduct.model_3d_path"
                    :poster-url="selectedProduct.images[0]?.path"
                    :title="pickLocalized(selectedProduct.name)"
                    :auto-rotate="selectedProduct.model_3d_config?.auto_rotate ?? true"
                />
                <img
                    v-else-if="selectedProduct.images[0]"
                    :src="safeAssetUrl(selectedProduct.images[0].path) || ''"
                    :alt="pickLocalized(selectedProduct.name)"
                    class="mt-3 h-52 w-full rounded-xl object-cover"
                />

                <p v-if="pickLocalized(selectedProduct.description)" class="mt-4 text-sm leading-relaxed" style="color: var(--menu-muted)">
                    {{ pickLocalized(selectedProduct.description) }}
                </p>

                <div class="mt-4 flex flex-wrap items-center gap-3 text-xs font-medium">
                    <span
                        class="inline-flex items-center gap-1 rounded-full px-2.5 py-1"
                        :class="selectedProduct.is_available ? 'bg-emerald-500/10 text-emerald-600' : 'bg-red-500/10 text-red-600'"
                    >
                        <CheckCircle2 v-if="selectedProduct.is_available" class="h-3.5 w-3.5" />
                        <XCircle v-else class="h-3.5 w-3.5" />
                        {{ selectedProduct.is_available ? t('public_menu.available') : t('public_menu.unavailable') }}
                    </span>
                    <span v-if="selectedProduct.prep_time_minutes" class="inline-flex items-center gap-1" style="color: var(--menu-muted)">
                        <Clock class="h-3.5 w-3.5" /> {{ selectedProduct.prep_time_minutes }} {{ t('public_menu.prep_minutes') }}
                    </span>
                    <span v-if="selectedProduct.calories" class="inline-flex items-center gap-1" style="color: var(--menu-muted)">
                        <Flame class="h-3.5 w-3.5" /> {{ selectedProduct.calories }} {{ t('public_menu.calories_unit') }}
                    </span>
                </div>

                <div v-if="selectedProduct.variations.length > 0" class="mt-5 space-y-2">
                    <p class="text-xs font-bold tracking-wide uppercase" style="color: var(--menu-muted)">
                        {{ t('public_menu.variations') }}
                    </p>
                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                        <button
                            v-for="v in selectedProduct.variations"
                            :key="v.id"
                            type="button"
                            class="flex items-center justify-between border px-3 py-2 text-xs font-semibold transition"
                            :class="radiusClass"
                            :style="
                                selectedVariationId === v.id
                                    ? { borderColor: 'var(--menu-primary)', backgroundColor: 'color-mix(in srgb, var(--menu-primary) 12%, transparent)' }
                                    : { borderColor: 'color-mix(in srgb, var(--menu-muted) 25%, transparent)' }
                            "
                            @click="selectedVariationId = v.id"
                        >
                            <span>{{ pickLocalized(v.name) }}</span>
                            <span style="color: var(--menu-primary)">
                                {{
                                    v.pricing_mode === 'override' && v.price_minor !== null
                                        ? formatPrice(v.price_minor)
                                        : formatPrice((selectedProduct.base_price_minor || 0) + (v.price_delta_minor || 0))
                                }}
                            </span>
                        </button>
                    </div>
                </div>

                <div v-if="selectedProduct.extras.length > 0" class="mt-5 space-y-2">
                    <p class="text-xs font-bold tracking-wide uppercase" style="color: var(--menu-muted)">
                        {{ t('public_menu.extras') }}
                    </p>
                    <ul class="space-y-1.5 text-xs">
                        <li
                            v-for="extra in selectedProduct.extras"
                            :key="extra.id"
                            class="flex items-center justify-between border px-3 py-2"
                            :class="radiusClass"
                            style="border-color: color-mix(in srgb, var(--menu-muted) 20%, transparent)"
                        >
                            <span>{{ pickLocalized(extra.name) }}</span>
                            <div class="flex items-center gap-2.5">
                                <span class="font-semibold" style="color: var(--menu-primary)">+{{ formatPrice(extra.price_minor) }}</span>
                                <div v-if="orderable && selectedProduct.is_available" class="inline-flex items-center gap-1.5">
                                    <button
                                        type="button"
                                        class="rounded-md border p-1"
                                        style="border-color: color-mix(in srgb, var(--menu-muted) 28%, transparent)"
                                        @click="setExtraQty(extra.id, -1, extra.max_quantity)"
                                    >
                                        <Minus class="h-3 w-3" />
                                    </button>
                                    <span class="w-4 text-center font-bold">{{ selectedExtraQty[extra.id] ?? 0 }}</span>
                                    <button
                                        type="button"
                                        class="rounded-md border p-1"
                                        style="border-color: color-mix(in srgb, var(--menu-muted) 28%, transparent)"
                                        @click="setExtraQty(extra.id, 1, extra.max_quantity)"
                                    >
                                        <Plus class="h-3 w-3" />
                                    </button>
                                </div>
                            </div>
                        </li>
                    </ul>
                </div>

                <div v-if="selectedProduct.allergens && selectedProduct.allergens.length > 0" class="mt-4 flex flex-wrap items-center gap-1.5 text-xs">
                    <AlertCircle class="h-3.5 w-3.5 text-amber-500" />
                    <span class="font-semibold">{{ t('public_menu.allergens') }}:</span>
                    <span style="color: var(--menu-muted)">{{ selectedProduct.allergens.join(', ') }}</span>
                </div>

                <div v-if="orderable && selectedProduct.is_available" class="mt-4 space-y-3 border-t pt-4" style="border-color: color-mix(in srgb, var(--menu-muted) 16%, transparent)">
                    <div>
                        <label class="mb-1 block text-xs font-semibold" style="color: var(--menu-muted)">{{ t('ordering.item_notes') }}</label>
                        <input
                            v-model="modalNotes"
                            type="text"
                            maxlength="240"
                            class="w-full border px-3 py-2 text-xs outline-none"
                            :class="radiusClass"
                            style="background-color: var(--menu-bg); border-color: color-mix(in srgb, var(--menu-muted) 25%, transparent)"
                        />
                    </div>
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-semibold" style="color: var(--menu-muted)">{{ t('ordering.quantity') }}</span>
                        <div class="inline-flex items-center gap-2">
                            <button
                                type="button"
                                class="rounded-lg border p-1.5"
                                style="border-color: color-mix(in srgb, var(--menu-muted) 28%, transparent)"
                                @click="modalQuantity = Math.max(1, modalQuantity - 1)"
                            >
                                <Minus class="h-3.5 w-3.5" />
                            </button>
                            <span class="w-6 text-center text-sm font-bold">{{ modalQuantity }}</span>
                            <button
                                type="button"
                                class="rounded-lg border p-1.5"
                                style="border-color: color-mix(in srgb, var(--menu-muted) 28%, transparent)"
                                @click="modalQuantity = Math.min(50, modalQuantity + 1)"
                            >
                                <Plus class="h-3.5 w-3.5" />
                            </button>
                        </div>
                    </div>
                </div>

                <div class="mt-6 flex items-center justify-between border-t pt-4" style="border-color: color-mix(in srgb, var(--menu-muted) 20%, transparent)">
                    <span class="text-lg font-bold" style="color: var(--menu-primary)">
                        {{ formatPrice(orderable ? activeModalTotalMinor : activeProductPriceMinor) }}
                    </span>
                    <div class="flex items-center gap-2">
                        <button
                            v-if="orderable && selectedProduct.is_available"
                            type="button"
                            class="inline-flex items-center gap-1.5 px-4 py-2 text-xs font-semibold text-white transition"
                            :class="radiusClass"
                            style="background-color: var(--menu-primary)"
                            @click="confirmModalAdd"
                        >
                            <ShoppingBag class="h-3.5 w-3.5" />
                            {{ t('ordering.add_to_cart') }}
                        </button>
                        <button
                            type="button"
                            class="px-4 py-2 text-xs font-semibold transition"
                            :class="[radiusClass, orderable && selectedProduct.is_available ? 'border' : 'text-white']"
                            :style="orderable && selectedProduct.is_available ? { borderColor: 'color-mix(in srgb, var(--menu-muted) 28%, transparent)' } : { backgroundColor: 'var(--menu-primary)' }"
                            @click="selectedProduct = null"
                        >
                            {{ t('public_menu.close') }}
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
