<script setup lang="ts">
import { computed, nextTick, onMounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import {
    Armchair,
    Ban,
    Check,
    CheckCircle2,
    Copy,
    Download,
    ExternalLink,
    ImageDown,
    Plus,
    Printer,
    QrCode,
    RefreshCw,
    Sparkles,
    UtensilsCrossed,
    X,
    XCircle,
} from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import QrBrandedCard, { type QrCardFormat, type QrCardPreset } from '@/components/qr/QrBrandedCard.vue';
import { api } from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import type { MenuSummary, QrCodeRecord, RestaurantSummary, RestaurantTableRecord } from '@/types';

const { t, locale } = useI18n();
const auth = useAuthStore();

const qrCodes = ref<QrCodeRecord[]>([]);
const tables = ref<RestaurantTableRecord[]>([]);
const menus = ref<MenuSummary[]>([]);
const profileRestaurant = ref<RestaurantSummary | null>(null);
const loading = ref(true);
const error = ref<string | null>(null);
const showCreateModal = ref(false);
const printTarget = ref<QrCodeRecord | null>(null);
const printAllMode = ref(false);
const copiedId = ref<number | null>(null);
const submitting = ref(false);
const exportingPng = ref(false);
const studioCardRef = ref<InstanceType<typeof QrBrandedCard> | null>(null);

const form = reactive({
    qr_type: 'table' as QrCodeRecord['qr_type'],
    label: '',
    table_id: '',
    menu_id: '',
});

const cardPrefs = reactive<{
    preset: QrCardPreset;
    format: QrCardFormat;
    showCover: boolean;
    showContact: boolean;
    showSteps: boolean;
    customNote: string;
}>({
    preset: 'brand',
    format: 'tent',
    showCover: true,
    showContact: true,
    showSteps: true,
    customNote: '',
});

const activeBrandRestaurant = computed<RestaurantSummary | null>(
    () => profileRestaurant.value ?? auth.activeRestaurant ?? null
);

const activeBrandName = computed(() => {
    const r = activeBrandRestaurant.value;
    if (!r) return 'RestoFlow';
    return r.translations?.[locale.value]?.name || r.name || 'RestoFlow';
});

const defaultMenuConfig = computed(() => {
    const published =
        menus.value.find((m) => m.status === 'published' && m.published_config) ||
        menus.value.find((m) => m.published_config || m.draft_config) ||
        null;
    return published?.published_config || published?.draft_config || null;
});

function resolveMenuConfigForQr(qr: QrCodeRecord | null) {
    if (!qr) return defaultMenuConfig.value;
    if (qr.menu?.published_config || qr.menu?.draft_config) {
        return qr.menu.published_config || qr.menu.draft_config;
    }
    const matched = qr.menu?.id ? menus.value.find((m) => m.id === qr.menu?.id) : null;
    return matched?.published_config || matched?.draft_config || defaultMenuConfig.value;
}

const brandAccentColors = computed(() => {
    const cfg = defaultMenuConfig.value;
    return {
        primary: cfg?.palette?.primary || '#0F172A',
        accent: cfg?.palette?.accent || '#B45309',
    };
});

const activeQrCodes = computed(() => qrCodes.value.filter((q) => q.is_active));

function storageKey(): string {
    const slug = activeBrandRestaurant.value?.slug || 'default';
    return `ros_qr_card_studio_${slug}`;
}

function hydrateCardPrefs(): void {
    try {
        const raw = localStorage.getItem(storageKey());
        if (!raw) return;
        const parsed = JSON.parse(raw);
        if (parsed && typeof parsed === 'object') {
            if (['brand', 'obsidian_gold', 'coastal_azure', 'botanical_linen'].includes(parsed.preset)) {
                cardPrefs.preset = parsed.preset;
            }
            if (['tent', 'coaster', 'banner'].includes(parsed.format)) {
                cardPrefs.format = parsed.format;
            }
            if (typeof parsed.showCover === 'boolean') cardPrefs.showCover = parsed.showCover;
            if (typeof parsed.showContact === 'boolean') cardPrefs.showContact = parsed.showContact;
            if (typeof parsed.showSteps === 'boolean') cardPrefs.showSteps = parsed.showSteps;
            if (typeof parsed.customNote === 'string') cardPrefs.customNote = parsed.customNote;
        }
    } catch {
        // ignore storage errors
    }
}

watch(
    () => ({ ...cardPrefs }),
    (next) => {
        try {
            localStorage.setItem(storageKey(), JSON.stringify(next));
        } catch {
            // ignore storage errors
        }
    },
    { deep: true }
);

function svgDataUri(svg: string | undefined): string {
    if (!svg) return '';
    return `data:image/svg+xml;utf8,${encodeURIComponent(svg)}`;
}

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const [qrRes, tableRes, menuRes, profileRes] = await Promise.all([
            api.get('/restaurant/qr-codes'),
            api.get('/restaurant/tables'),
            api.get('/restaurant/menus'),
            api.get('/restaurant/profile').catch(() => ({ data: { data: null } })),
        ]);
        qrCodes.value = qrRes.data.data || [];
        tables.value = tableRes.data.data || [];
        menus.value = menuRes.data.data || [];
        const prof = profileRes?.data?.data;
        profileRestaurant.value = prof && !Array.isArray(prof) && typeof prof === 'object' ? prof : null;
        hydrateCardPrefs();
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to load QR codes.';
    } finally {
        loading.value = false;
    }
}

async function createQr(): Promise<void> {
    if (submitting.value) return;
    submitting.value = true;
    error.value = null;
    try {
        await api.post('/restaurant/qr-codes', {
            qr_type: form.qr_type,
            label: form.label.trim(),
            table_id: form.qr_type === 'table' && form.table_id ? Number(form.table_id) : undefined,
            menu_id: form.menu_id ? Number(form.menu_id) : undefined,
        });
        showCreateModal.value = false;
        form.label = '';
        form.table_id = '';
        form.menu_id = '';
        await load();
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to create QR code.';
    } finally {
        submitting.value = false;
    }
}

async function regenerateQr(qr: QrCodeRecord): Promise<void> {
    error.value = null;
    try {
        await api.post(`/restaurant/qr-codes/${qr.id}/regenerate`);
        await load();
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to regenerate token.';
    }
}

async function revokeQr(qr: QrCodeRecord): Promise<void> {
    error.value = null;
    try {
        await api.post(`/restaurant/qr-codes/${qr.id}/revoke`);
        await load();
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to revoke QR code.';
    }
}

async function downloadFile(qr: QrCodeRecord, format: 'svg' | 'png'): Promise<void> {
    error.value = null;
    try {
        const res = await api.get(`/restaurant/qr-codes/${qr.id}/download`, {
            params: { format },
            responseType: 'blob',
        });
        const blobUrl = URL.createObjectURL(res.data);
        const link = document.createElement('a');
        link.href = blobUrl;
        link.download = `qr-${qr.qr_type}-${qr.uuid}.${format}`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(blobUrl);
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Failed to download QR asset.';
    }
}

async function copyUrl(qr: QrCodeRecord): Promise<void> {
    const url = qr.public_url || `${window.location.origin}/q/${qr.token}`;
    try {
        await navigator.clipboard.writeText(url);
        copiedId.value = qr.id;
        setTimeout(() => {
            copiedId.value = null;
        }, 1800);
    } catch {
        error.value = null;
    }
}

function openCardStudio(qr: QrCodeRecord): void {
    printAllMode.value = false;
    printTarget.value = qr;
}

async function printAllActiveCards(): Promise<void> {
    if (activeQrCodes.value.length === 0) return;
    printTarget.value = null;
    printAllMode.value = true;
    await nextTick();
    window.print();
}

async function downloadBrandedCardPng(): Promise<void> {
    if (!studioCardRef.value || exportingPng.value) return;
    exportingPng.value = true;
    try {
        await studioCardRef.value.exportCardPng();
    } finally {
        exportingPng.value = false;
    }
}

function triggerPrint(): void {
    window.print();
}

const presetOptions: Array<{
    id: QrCardPreset;
    labelKey: string;
    swatches: [string, string];
}> = [
    { id: 'brand', labelKey: 'qr_studio.theme_brand', swatches: ['#18181B', '#B45309'] },
    { id: 'obsidian_gold', labelKey: 'qr_studio.theme_obsidian_gold', swatches: ['#0B0F17', '#D4AF37'] },
    { id: 'coastal_azure', labelKey: 'qr_studio.theme_coastal_azure', swatches: ['#0B3954', '#0D9488'] },
    { id: 'botanical_linen', labelKey: 'qr_studio.theme_botanical_linen', swatches: ['#14532D', '#B45309'] },
];

const formatOptions: Array<{ id: QrCardFormat; labelKey: string }> = [
    { id: 'tent', labelKey: 'qr_studio.format_tent' },
    { id: 'coaster', labelKey: 'qr_studio.format_coaster' },
    { id: 'banner', labelKey: 'qr_studio.format_banner' },
];

onMounted(load);
</script>

<template>
    <RestaurantLayout v-slot="{ darkTheme }">
        <div class="space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span
                            class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                            :class="darkTheme ? 'bg-teal-500/15 text-teal-300' : 'bg-teal-500/10 text-teal-700'"
                        >
                            <Sparkles class="h-3 w-3" /> {{ activeBrandName }}
                        </span>
                    </div>
                    <h1 class="mt-1.5 text-2xl font-bold tracking-tight" :class="darkTheme ? 'text-white' : 'text-(--ros-text-primary)'">
                        {{ t('qr.title') }}
                    </h1>
                    <p class="mt-1 text-sm" :class="darkTheme ? 'text-slate-400' : 'text-(--ros-text-secondary)'">
                        {{ t('qr.subtitle') }}
                    </p>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    <button
                        v-if="activeQrCodes.length > 0"
                        type="button"
                        data-print-all-cards
                        class="inline-flex items-center gap-2 rounded-xl border px-4 py-2.5 text-sm font-semibold transition"
                        :class="
                            darkTheme
                                ? 'border-slate-700 bg-slate-900 text-slate-100 hover:bg-slate-800'
                                : 'border-(--ros-border) bg-white text-(--ros-text-primary) hover:bg-slate-50'
                        "
                        @click="printAllActiveCards"
                    >
                        <Printer class="h-4 w-4 text-(--ros-primary)" />
                        {{ t('qr_studio.print_all_active') }}
                    </button>
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl bg-(--ros-primary) px-4 py-2.5 text-sm font-semibold text-white transition hover:bg-(--ros-primary-hover)"
                        @click="showCreateModal = true"
                    >
                        <Plus class="h-4 w-4" />
                        {{ t('qr.create_qr') }}
                    </button>
                </div>
            </div>

            <div
                v-if="error"
                class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm font-medium text-red-700 dark:text-red-300"
            >
                {{ error }}
            </div>

            <SkeletonLoader v-if="loading" variant="cards" :columns="3" :count="3" />

            <div
                v-else-if="qrCodes.length === 0"
                class="rounded-2xl border border-dashed p-12 text-center"
                :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-white'"
            >
                <QrCode class="mx-auto h-10 w-10 text-(--ros-text-secondary)" />
                <p class="mt-3 text-sm font-medium text-(--ros-text-secondary)">{{ t('qr.empty') }}</p>
            </div>

            <div v-else class="grid grid-cols-1 gap-5 md:grid-cols-2 xl:grid-cols-3">
                <article
                    v-for="qr in qrCodes"
                    :key="qr.id"
                    class="group flex flex-col justify-between overflow-hidden rounded-2xl border shadow-2xs transition hover:shadow-md"
                    :class="[
                        darkTheme ? 'border-slate-800 bg-slate-900/95' : 'border-(--ros-border) bg-white',
                        !qr.is_active ? 'opacity-65' : '',
                    ]"
                >
                    <!-- Branded Top Accent Strip -->
                    <div
                        class="flex items-center justify-between gap-2 px-5 py-2.5 text-white"
                        :style="{
                            background: `linear-gradient(120deg, ${brandAccentColors.primary} 0%, ${brandAccentColors.accent} 100%)`,
                        }"
                    >
                        <div class="flex min-w-0 items-center gap-2">
                            <UtensilsCrossed class="h-3.5 w-3.5 shrink-0 opacity-90" />
                            <span class="truncate text-[11px] font-bold tracking-wide">
                                {{ activeBrandName }}
                            </span>
                        </div>
                        <span
                            class="inline-flex shrink-0 items-center gap-1 rounded-full px-2 py-0.5 text-[10px] font-bold backdrop-blur-xs"
                            :class="qr.is_active ? 'bg-emerald-400/20 text-emerald-100' : 'bg-red-400/25 text-red-100'"
                        >
                            <CheckCircle2 v-if="qr.is_active" class="h-3 w-3" />
                            <XCircle v-else class="h-3 w-3" />
                            {{ qr.is_active ? t('qr.active') : t('qr.revoked') }}
                        </span>
                    </div>

                    <!-- Main Card Body -->
                    <div class="flex flex-1 flex-col justify-between p-5">
                        <div class="flex items-start gap-4">
                            <button
                                type="button"
                                class="relative h-24 w-24 shrink-0 overflow-hidden rounded-xl border bg-white p-2 shadow-2xs transition group-hover:scale-[1.02]"
                                :style="{ borderColor: `${brandAccentColors.accent}55` }"
                                :aria-label="t('qr.print_label')"
                                @click="openCardStudio(qr)"
                            >
                                <img
                                    v-if="qr.svg_preview"
                                    :src="svgDataUri(qr.svg_preview)"
                                    :alt="qr.label"
                                    class="h-full w-full object-contain"
                                />
                            </button>

                            <div class="min-w-0 flex-1 space-y-1">
                                <span
                                    class="inline-block text-[10px] font-bold uppercase tracking-wider"
                                    :style="{ color: brandAccentColors.accent }"
                                >
                                    {{ t(`qr.type_${qr.qr_type}`) }}
                                </span>

                                <h2
                                    class="truncate text-base font-bold leading-snug"
                                    :class="darkTheme ? 'text-white' : 'text-(--ros-text-primary)'"
                                >
                                    {{ qr.label }}
                                </h2>

                                <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                                    <span
                                        v-if="qr.table"
                                        class="inline-flex items-center gap-1 rounded-md px-2 py-0.5 font-semibold"
                                        :class="darkTheme ? 'bg-slate-800 text-slate-200' : 'bg-slate-100 text-slate-700'"
                                    >
                                        <Armchair class="h-3 w-3 text-(--ros-primary)" />
                                        {{ qr.table.code }}<template v-if="qr.table.zone"> · {{ qr.table.zone }}</template>
                                    </span>
                                    <span
                                        v-if="qr.menu"
                                        class="truncate rounded-md px-2 py-0.5 font-mono"
                                        :class="darkTheme ? 'bg-slate-800 text-slate-300' : 'bg-slate-100 text-slate-600'"
                                    >
                                        /{{ qr.menu.slug }}
                                    </span>
                                </div>

                                <p
                                    class="pt-0.5 text-xs font-semibold"
                                    :class="darkTheme ? 'text-slate-400' : 'text-(--ros-text-secondary)'"
                                >
                                    {{ qr.scan_count }} {{ t('qr.scans') }}
                                </p>
                            </div>
                        </div>

                        <!-- Clean Non-Cramped Action Area -->
                        <div class="mt-4 space-y-2.5 border-t pt-3.5" :class="darkTheme ? 'border-slate-800' : 'border-(--ros-border)'">
                            <button
                                type="button"
                                data-open-qr-studio
                                class="flex w-full items-center justify-center gap-2 rounded-xl bg-(--ros-primary) px-3 py-2 text-xs font-bold text-white shadow-2xs transition hover:bg-(--ros-primary-hover)"
                                @click="openCardStudio(qr)"
                            >
                                <Sparkles class="h-3.5 w-3.5" />
                                <Printer class="h-3.5 w-3.5" />
                                <span>{{ t('qr.print_label') }}</span>
                            </button>

                            <div class="grid grid-cols-2 gap-1.5 sm:grid-cols-4">
                                <button
                                    type="button"
                                    class="inline-flex items-center justify-center gap-1 rounded-lg border px-2 py-1.5 text-[11px] font-semibold transition"
                                    :class="darkTheme ? 'border-slate-700 text-slate-200 hover:bg-slate-800' : 'border-(--ros-border) text-(--ros-text-primary) hover:bg-slate-50'"
                                    @click="downloadFile(qr, 'png')"
                                >
                                    <Download class="h-3 w-3 shrink-0" />
                                    <span class="truncate">PNG</span>
                                </button>
                                <button
                                    type="button"
                                    class="inline-flex items-center justify-center gap-1 rounded-lg border px-2 py-1.5 text-[11px] font-semibold transition"
                                    :class="darkTheme ? 'border-slate-700 text-slate-200 hover:bg-slate-800' : 'border-(--ros-border) text-(--ros-text-primary) hover:bg-slate-50'"
                                    @click="downloadFile(qr, 'svg')"
                                >
                                    <Download class="h-3 w-3 shrink-0" />
                                    <span class="truncate">SVG</span>
                                </button>
                                <button
                                    type="button"
                                    class="inline-flex items-center justify-center gap-1 rounded-lg border px-2 py-1.5 text-[11px] font-semibold transition"
                                    :class="darkTheme ? 'border-slate-700 text-slate-200 hover:bg-slate-800' : 'border-(--ros-border) text-(--ros-text-primary) hover:bg-slate-50'"
                                    @click="copyUrl(qr)"
                                >
                                    <Check v-if="copiedId === qr.id" class="h-3 w-3 shrink-0 text-emerald-500" />
                                    <Copy v-else class="h-3 w-3 shrink-0" />
                                    <span class="truncate">{{ copiedId === qr.id ? t('qr.copied') : t('qr.copy_url') }}</span>
                                </button>
                                <RouterLink
                                    v-if="qr.is_active"
                                    :to="`/q/${qr.token}`"
                                    target="_blank"
                                    class="inline-flex items-center justify-center gap-1 rounded-lg border px-2 py-1.5 text-[11px] font-semibold transition"
                                    :class="darkTheme ? 'border-slate-700 text-slate-200 hover:bg-slate-800' : 'border-(--ros-border) text-(--ros-text-primary) hover:bg-slate-50'"
                                >
                                    <ExternalLink class="h-3 w-3 shrink-0" />
                                    <span class="truncate">{{ t('qr.open_link') }}</span>
                                </RouterLink>
                            </div>

                            <div class="flex items-center justify-between gap-2 pt-1 text-[11px]">
                                <button
                                    type="button"
                                    class="inline-flex items-center gap-1 font-semibold text-amber-500 transition hover:underline"
                                    @click="regenerateQr(qr)"
                                >
                                    <RefreshCw class="h-3 w-3" /> {{ t('qr.regenerate') }}
                                </button>
                                <button
                                    v-if="qr.is_active"
                                    type="button"
                                    class="inline-flex items-center gap-1 font-semibold text-red-500 transition hover:underline"
                                    @click="revokeQr(qr)"
                                >
                                    <Ban class="h-3 w-3" /> {{ t('qr.revoke') }}
                                </button>
                            </div>
                        </div>
                    </div>
                </article>
            </div>
        </div>

        <!-- CREATE QR MODAL -->
        <div v-if="showCreateModal" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4 backdrop-blur-xs" role="dialog" aria-modal="true">
            <form
                class="w-full max-w-md rounded-2xl border border-(--ros-border) bg-white p-6 shadow-2xl dark:border-slate-800 dark:bg-slate-900"
                @submit.prevent="createQr"
            >
                <div class="flex items-center justify-between border-b border-(--ros-border) pb-3 dark:border-slate-800">
                    <h2 class="text-base font-bold">{{ t('qr.create_qr') }}</h2>
                    <button type="button" @click="showCreateModal = false"><X class="h-5 w-5 text-slate-400" /></button>
                </div>

                <div class="mt-4 space-y-3">
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('qr.qr_type') }}</label>
                        <select v-model="form.qr_type" class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                            <option value="table">{{ t('qr.type_table') }}</option>
                            <option value="restaurant">{{ t('qr.type_restaurant') }}</option>
                            <option value="takeaway">{{ t('qr.type_takeaway') }}</option>
                            <option value="campaign">{{ t('qr.type_campaign') }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('qr.label') }} *</label>
                        <input v-model="form.label" required minlength="2" class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800" />
                    </div>

                    <div v-if="form.qr_type === 'table'">
                        <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('qr.target_table') }} *</label>
                        <select v-model="form.table_id" required class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                            <option value="" disabled>--</option>
                            <option v-for="tb in tables" :key="tb.id" :value="String(tb.id)">
                                {{ tb.code }} — {{ tb.name?.[locale] || tb.name?.en }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('qr.target_menu') }}</label>
                        <select v-model="form.menu_id" class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                            <option value="">{{ t('qr.any_default_menu') }}</option>
                            <option v-for="m in menus" :key="m.id" :value="String(m.id)">
                                {{ m.name?.[locale] || m.name?.en || m.slug }}
                            </option>
                        </select>
                    </div>
                </div>

                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="rounded-xl border border-(--ros-border) px-4 py-2 text-xs font-semibold" @click="showCreateModal = false">
                        {{ t('common.cancel') }}
                    </button>
                    <button type="submit" :disabled="submitting" class="rounded-xl bg-(--ros-primary) px-4 py-2 text-xs font-semibold text-white">
                        {{ t('qr.create_qr') }}
                    </button>
                </div>
            </form>
        </div>

        <!-- RESTAURANT BRANDED QR CARD STUDIO MODAL -->
        <div
            v-if="printTarget"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 p-4 backdrop-blur-sm print:hidden"
            role="dialog"
            aria-modal="true"
            @click.self="printTarget = null"
        >
            <div
                class="flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-3xl border shadow-2xl"
                :class="darkTheme ? 'border-slate-800 bg-slate-900 text-white' : 'border-(--ros-border) bg-white text-(--ros-text-primary)'"
            >
                <!-- Studio Header -->
                <div class="flex items-center justify-between gap-4 border-b px-6 py-4" :class="darkTheme ? 'border-slate-800' : 'border-(--ros-border)'">
                    <div class="min-w-0">
                        <h2 class="flex items-center gap-2 text-base font-bold sm:text-lg">
                            <Sparkles class="h-4 w-4 text-(--ros-primary)" />
                            <span class="truncate">{{ t('qr_studio.designer_title') }}</span>
                        </h2>
                        <p class="mt-0.5 text-xs" :class="darkTheme ? 'text-slate-400' : 'text-(--ros-text-secondary)'">
                            {{ t('qr_studio.designer_subtitle') }}
                        </p>
                    </div>
                    <button
                        type="button"
                        :aria-label="t('common.close')"
                        class="rounded-xl p-2 transition"
                        :class="darkTheme ? 'text-slate-400 hover:bg-slate-800' : 'text-slate-500 hover:bg-slate-100'"
                        @click="printTarget = null"
                    >
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <!-- Two-Column Studio Workspace -->
                <div class="grid flex-1 grid-cols-1 gap-6 overflow-y-auto p-6 lg:grid-cols-12">
                    <!-- Controls Column -->
                    <div class="space-y-5 lg:col-span-5">
                        <div>
                            <label class="mb-2 block text-xs font-bold uppercase tracking-wider" :class="darkTheme ? 'text-slate-400' : 'text-(--ros-text-secondary)'">
                                {{ t('qr_studio.theme_label') }}
                            </label>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    v-for="opt in presetOptions"
                                    :key="opt.id"
                                    type="button"
                                    :data-qr-preset="opt.id"
                                    class="flex items-center gap-2.5 rounded-xl border p-2.5 text-start text-xs font-semibold transition"
                                    :class="
                                        cardPrefs.preset === opt.id
                                            ? 'border-(--ros-primary) bg-(--ros-primary)/10 text-(--ros-primary) ring-1 ring-(--ros-primary)'
                                            : darkTheme
                                              ? 'border-slate-700 bg-slate-800/60 text-slate-200 hover:border-slate-600'
                                              : 'border-(--ros-border) bg-slate-50 text-(--ros-text-primary) hover:bg-slate-100'
                                    "
                                    @click="cardPrefs.preset = opt.id"
                                >
                                    <span class="flex shrink-0 -space-x-1">
                                        <span
                                            class="h-4 w-4 rounded-full ring-1 ring-white/40"
                                            :style="{
                                                backgroundColor:
                                                    opt.id === 'brand' ? brandAccentColors.primary : opt.swatches[0],
                                            }"
                                        />
                                        <span
                                            class="h-4 w-4 rounded-full ring-1 ring-white/40"
                                            :style="{
                                                backgroundColor:
                                                    opt.id === 'brand' ? brandAccentColors.accent : opt.swatches[1],
                                            }"
                                        />
                                    </span>
                                    <span class="truncate">{{ t(opt.labelKey) }}</span>
                                </button>
                            </div>
                        </div>

                        <div>
                            <label class="mb-2 block text-xs font-bold uppercase tracking-wider" :class="darkTheme ? 'text-slate-400' : 'text-(--ros-text-secondary)'">
                                {{ t('qr_studio.format_label') }}
                            </label>
                            <div class="grid grid-cols-3 gap-2">
                                <button
                                    v-for="fmt in formatOptions"
                                    :key="fmt.id"
                                    type="button"
                                    :data-qr-format="fmt.id"
                                    class="rounded-xl border px-2.5 py-2 text-center text-xs font-semibold transition"
                                    :class="
                                        cardPrefs.format === fmt.id
                                            ? 'border-(--ros-primary) bg-(--ros-primary) text-white'
                                            : darkTheme
                                              ? 'border-slate-700 bg-slate-800/60 text-slate-200 hover:bg-slate-800'
                                              : 'border-(--ros-border) bg-slate-50 text-(--ros-text-primary) hover:bg-slate-100'
                                    "
                                    @click="cardPrefs.format = fmt.id"
                                >
                                    {{ t(fmt.labelKey) }}
                                </button>
                            </div>
                        </div>

                        <div class="space-y-2.5 rounded-2xl border p-3.5 text-xs" :class="darkTheme ? 'border-slate-800 bg-slate-950/50' : 'border-(--ros-border) bg-slate-50'">
                            <label class="flex cursor-pointer items-center justify-between gap-2 font-medium">
                                <span>{{ t('qr_studio.show_cover') }}</span>
                                <input v-model="cardPrefs.showCover" type="checkbox" class="h-4 w-4 rounded accent-(--ros-primary)" />
                            </label>
                            <label class="flex cursor-pointer items-center justify-between gap-2 font-medium">
                                <span>{{ t('qr_studio.show_contact') }}</span>
                                <input v-model="cardPrefs.showContact" type="checkbox" class="h-4 w-4 rounded accent-(--ros-primary)" />
                            </label>
                            <label class="flex cursor-pointer items-center justify-between gap-2 font-medium">
                                <span>{{ t('qr_studio.show_steps') }}</span>
                                <input v-model="cardPrefs.showSteps" type="checkbox" class="h-4 w-4 rounded accent-(--ros-primary)" />
                            </label>
                        </div>

                        <div>
                            <label class="mb-1.5 block text-xs font-semibold" :class="darkTheme ? 'text-slate-300' : 'text-(--ros-text-secondary)'">
                                {{ t('qr_studio.custom_note_label') }}
                            </label>
                            <input
                                v-model="cardPrefs.customNote"
                                type="text"
                                maxlength="80"
                                :placeholder="t('qr_studio.custom_note_placeholder')"
                                class="w-full rounded-xl border px-3 py-2 text-xs focus:border-(--ros-primary) focus:outline-none"
                                :class="darkTheme ? 'border-slate-700 bg-slate-800 text-white' : 'border-(--ros-border) bg-white'"
                            />
                        </div>

                        <p class="inline-flex items-center gap-1.5 text-[11px] font-medium text-emerald-500">
                            <CheckCircle2 class="h-3.5 w-3.5" /> {{ t('qr_studio.saved_brand_pref') }}
                        </p>
                    </div>

                    <!-- Live Branded Card Stage -->
                    <div
                        class="flex items-center justify-center rounded-2xl border p-5 sm:p-8 lg:col-span-7"
                        :class="darkTheme ? 'border-slate-800 bg-slate-950' : 'border-(--ros-border) bg-slate-100'"
                    >
                        <QrBrandedCard
                            ref="studioCardRef"
                            :qr="printTarget"
                            :restaurant="activeBrandRestaurant"
                            :menu-palette="resolveMenuConfigForQr(printTarget)?.palette"
                            :heading-font="resolveMenuConfigForQr(printTarget)?.typography?.heading_font"
                            :arabic-font="resolveMenuConfigForQr(printTarget)?.typography?.arabic_font"
                            :preset="cardPrefs.preset"
                            :format="cardPrefs.format"
                            :show-cover="cardPrefs.showCover"
                            :show-contact="cardPrefs.showContact"
                            :show-steps="cardPrefs.showSteps"
                            :custom-note="cardPrefs.customNote"
                        />
                    </div>
                </div>

                <!-- Studio Actions Footer -->
                <div class="flex flex-wrap items-center justify-end gap-2.5 border-t px-6 py-4" :class="darkTheme ? 'border-slate-800 bg-slate-900' : 'border-(--ros-border) bg-slate-50'">
                    <button
                        type="button"
                        class="rounded-xl border px-4 py-2 text-xs font-semibold transition"
                        :class="darkTheme ? 'border-slate-700 text-slate-200 hover:bg-slate-800' : 'border-(--ros-border) bg-white text-slate-700 hover:bg-slate-100'"
                        @click="printTarget = null"
                    >
                        {{ t('common.cancel') }}
                    </button>
                    <button
                        type="button"
                        data-download-branded-card
                        :disabled="exportingPng"
                        class="inline-flex items-center gap-1.5 rounded-xl border px-4 py-2 text-xs font-semibold transition"
                        :class="darkTheme ? 'border-teal-500/40 bg-teal-500/15 text-teal-300 hover:bg-teal-500/25' : 'border-teal-600/30 bg-teal-50 text-teal-800 hover:bg-teal-100'"
                        @click="downloadBrandedCardPng"
                    >
                        <ImageDown class="h-3.5 w-3.5" />
                        <span>{{ exportingPng ? t('qr_studio.downloading_card') : t('qr_studio.download_card_png') }}</span>
                    </button>
                    <button
                        type="button"
                        data-print-card-now
                        class="inline-flex items-center gap-1.5 rounded-xl bg-(--ros-primary) px-5 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-(--ros-primary-hover)"
                        @click="triggerPrint"
                    >
                        <Printer class="h-3.5 w-3.5" />
                        <span>{{ t('qr.print_now') }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- DEDICATED CLEAN PRINT SHEET (HIDDEN ON SCREEN, ISOLATED ON PAPER) -->
        <Teleport to="body">
            <div v-if="printTarget || printAllMode" id="qr-print-root" class="hidden print:block print:bg-white print:p-6">
                <div v-if="printTarget" class="flex min-h-[90vh] items-center justify-center">
                    <QrBrandedCard
                        :qr="printTarget"
                        :restaurant="activeBrandRestaurant"
                        :menu-palette="resolveMenuConfigForQr(printTarget)?.palette"
                        :heading-font="resolveMenuConfigForQr(printTarget)?.typography?.heading_font"
                        :arabic-font="resolveMenuConfigForQr(printTarget)?.typography?.arabic_font"
                        :preset="cardPrefs.preset"
                        :format="cardPrefs.format"
                        :show-cover="cardPrefs.showCover"
                        :show-contact="cardPrefs.showContact"
                        :show-steps="cardPrefs.showSteps"
                        :custom-note="cardPrefs.customNote"
                    />
                </div>
                <div v-else-if="printAllMode" class="grid grid-cols-2 gap-6">
                    <div v-for="item in activeQrCodes" :key="item.id" class="break-inside-avoid">
                        <QrBrandedCard
                            compact
                            :qr="item"
                            :restaurant="activeBrandRestaurant"
                            :menu-palette="resolveMenuConfigForQr(item)?.palette"
                            :heading-font="resolveMenuConfigForQr(item)?.typography?.heading_font"
                            :arabic-font="resolveMenuConfigForQr(item)?.typography?.arabic_font"
                            :preset="cardPrefs.preset"
                            format="tent"
                            :show-cover="cardPrefs.showCover"
                            :show-contact="cardPrefs.showContact"
                            :show-steps="cardPrefs.showSteps"
                            :custom-note="cardPrefs.customNote"
                        />
                    </div>
                </div>
            </div>
        </Teleport>
    </RestaurantLayout>
</template>

<style>
@media print {
    body {
        background: #ffffff !important;
        margin: 0 !important;
        -webkit-print-color-adjust: exact !important;
        print-color-adjust: exact !important;
    }

    #app {
        display: none !important;
    }

    #qr-print-root {
        display: block !important;
    }
}
</style>
