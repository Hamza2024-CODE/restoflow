<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import {
    Armchair,
    Box,
    Globe,
    MapPin,
    Megaphone,
    Phone,
    ShoppingBag,
    Smartphone,
    Sparkles,
    Users,
    UtensilsCrossed,
    Wifi,
} from 'lucide-vue-next';
import type { LocaleCode, QrCodeRecord, RestaurantSummary } from '@/types';

export type QrCardPreset = 'brand' | 'obsidian_gold' | 'coastal_azure' | 'botanical_linen';
export type QrCardFormat = 'tent' | 'coaster' | 'banner';

export interface QrCardPalette {
    outerBg: string;
    cardSurface: string;
    headerBg: string;
    headerBgEnd: string;
    accent: string;
    accentSoft: string;
    headerText: string;
    bodyText: string;
    mutedText: string;
    border: string;
    badgeBg: string;
    badgeText: string;
    darkCard: boolean;
}

const props = withDefaults(
    defineProps<{
        qr: QrCodeRecord;
        restaurant?: RestaurantSummary | null;
        menuPalette?: {
            background?: string;
            surface?: string;
            primary?: string;
            accent?: string;
            text?: string;
            muted?: string;
        } | null;
        headingFont?: string | null;
        arabicFont?: string | null;
        preset?: QrCardPreset;
        format?: QrCardFormat;
        showCover?: boolean;
        showContact?: boolean;
        showSteps?: boolean;
        customNote?: string;
        compact?: boolean;
    }>(),
    {
        restaurant: null,
        menuPalette: null,
        headingFont: null,
        arabicFont: null,
        preset: 'brand',
        format: 'tent',
        showCover: true,
        showContact: true,
        showSteps: true,
        customNote: '',
        compact: false,
    }
);

const { t, locale } = useI18n();

const currentLocale = computed(() => locale.value as LocaleCode);
const isRtl = computed(() => currentLocale.value === 'ar');

function safeAssetUrl(path: string | null | undefined): string | null {
    if (!path || typeof path !== 'string') return null;
    const trimmed = path.trim();
    if (!trimmed || trimmed.includes('..') || /^(javascript|data):/i.test(trimmed)) return null;
    if (trimmed.startsWith('http://') || trimmed.startsWith('https://') || trimmed.startsWith('/')) {
        return trimmed;
    }
    return `/storage/${trimmed.replace(/^\/+/, '')}`;
}

function svgDataUri(svg: string | undefined): string {
    if (!svg) return '';
    return `data:image/svg+xml;utf8,${encodeURIComponent(svg)}`;
}

function normalizeHex(hex: string | undefined | null, fallback: string): string {
    if (!hex || typeof hex !== 'string') return fallback;
    const clean = hex.trim();
    return /^#[0-9a-fA-F]{6}$/.test(clean) ? clean : fallback;
}

function isColorDark(hex: string): boolean {
    const clean = normalizeHex(hex, '#18181B').slice(1);
    const r = parseInt(clean.slice(0, 2), 16);
    const g = parseInt(clean.slice(2, 4), 16);
    const b = parseInt(clean.slice(4, 6), 16);
    return 0.2126 * r + 0.7152 * g + 0.0722 * b < 135;
}

const restaurantName = computed(() => {
    const loc = currentLocale.value;
    return (
        props.restaurant?.translations?.[loc]?.name ||
        props.restaurant?.name ||
        'RestoFlow Restaurant'
    );
});

const restaurantTagline = computed(() => {
    const loc = currentLocale.value;
    return (
        props.restaurant?.metadata?.cuisine_type ||
        props.restaurant?.translations?.[loc]?.description ||
        props.restaurant?.translations?.en?.description ||
        ''
    );
});

const logoUrl = computed(() => safeAssetUrl(props.restaurant?.logo_path));
const coverUrl = computed(() => (props.showCover ? safeAssetUrl(props.restaurant?.cover_path) : null));

const initials = computed(() => {
    const words = restaurantName.value
        .replace(/[^A-Za-z0-9\u0600-\u06FF\s]/g, ' ')
        .trim()
        .split(/\s+/)
        .filter((w) => !['restaurant', 'cafe', 'bistro', 'les', 'le', 'la', 'el', 'al'].includes(w.toLowerCase()));
    const source = words.length > 0 ? words : restaurantName.value.trim().split(/\s+/);
    if (source.length >= 2) {
        return `${source[0][0] || ''}${source[1][0] || ''}`.toUpperCase();
    }
    return (source[0]?.slice(0, 2) || 'RO').toUpperCase();
});

const themeColors = computed<QrCardPalette>(() => {
    if (props.preset === 'obsidian_gold') {
        return {
            outerBg: '#090C12',
            cardSurface: '#121621',
            headerBg: '#0B0F17',
            headerBgEnd: '#1E2538',
            accent: '#D4AF37',
            accentSoft: 'rgba(212, 175, 55, 0.16)',
            headerText: '#FBF7EE',
            bodyText: '#F8F4EA',
            mutedText: '#B7B09C',
            border: 'rgba(212, 175, 55, 0.42)',
            badgeBg: 'rgba(212, 175, 55, 0.16)',
            badgeText: '#F4D47C',
            darkCard: true,
        };
    }

    if (props.preset === 'coastal_azure') {
        return {
            outerBg: '#EFF6F9',
            cardSurface: '#FFFFFF',
            headerBg: '#0B3954',
            headerBgEnd: '#0D7377',
            accent: '#0D9488',
            accentSoft: 'rgba(13, 148, 136, 0.12)',
            headerText: '#FFFFFF',
            bodyText: '#0F172A',
            mutedText: '#475569',
            border: 'rgba(13, 148, 136, 0.28)',
            badgeBg: '#E6F7F5',
            badgeText: '#0F766E',
            darkCard: false,
        };
    }

    if (props.preset === 'botanical_linen') {
        return {
            outerBg: '#F6EFE2',
            cardSurface: '#FCF9F2',
            headerBg: '#14532D',
            headerBgEnd: '#1E3A2F',
            accent: '#B45309',
            accentSoft: 'rgba(180, 83, 9, 0.12)',
            headerText: '#FEF9EE',
            bodyText: '#1F2421',
            mutedText: '#5F5B53',
            border: 'rgba(180, 83, 9, 0.30)',
            badgeBg: 'rgba(180, 83, 9, 0.10)',
            badgeText: '#92400E',
            darkCard: false,
        };
    }

    // Dynamic "Restaurant Identity" preset derived directly from Menu Studio + Restaurant branding
    const pal = props.menuPalette;
    const primary = normalizeHex(pal?.primary, '#111827');
    const accent = normalizeHex(pal?.accent, '#B45309');
    const surface = normalizeHex(pal?.surface, '#FFFFFF');
    const bg = normalizeHex(pal?.background, '#FAF8F5');
    const text = normalizeHex(pal?.text, '#18181B');
    const muted = normalizeHex(pal?.muted, '#64748B');
    const darkSurface = isColorDark(surface);

    return {
        outerBg: bg,
        cardSurface: surface,
        headerBg: isColorDark(primary) ? primary : '#0F172A',
        headerBgEnd: accent,
        accent,
        accentSoft: `${accent}22`,
        headerText: '#FFFFFF',
        bodyText: text,
        mutedText: muted,
        border: `${accent}4D`,
        badgeBg: darkSurface ? `${accent}28` : `${accent}16`,
        badgeText: darkSurface ? '#FDE68A' : accent,
        darkCard: darkSurface,
    };
});

const fontFamilyStyle = computed(() => {
    const primaryFont = isRtl.value
        ? props.arabicFont || 'Cairo'
        : props.headingFont || 'Playfair Display';
    return `'${primaryFont}', 'Cairo', Georgia, serif`;
});

const qrTypeIcon = computed(() => {
    if (props.qr.qr_type === 'table') return Armchair;
    if (props.qr.qr_type === 'takeaway') return ShoppingBag;
    if (props.qr.qr_type === 'campaign') return Megaphone;
    return UtensilsCrossed;
});

const contactAddress = computed(() =>
    [props.restaurant?.address_line, props.restaurant?.city].filter(Boolean).join(', ')
);

const menuLabel = computed(() => {
    if (!props.qr.menu) return '';
    return (
        props.qr.menu.name?.[currentLocale.value] ||
        props.qr.menu.name?.en ||
        props.qr.menu.slug
    );
});

async function loadImageSafe(src: string): Promise<HTMLImageElement | null> {
    return new Promise((resolve) => {
        const img = new Image();
        img.crossOrigin = 'anonymous';
        img.onload = () => resolve(img);
        img.onerror = () => resolve(null);
        img.src = src;
    });
}

function drawRoundedRect(
    ctx: CanvasRenderingContext2D,
    x: number,
    y: number,
    w: number,
    h: number,
    r: number
): void {
    const radius = Math.min(r, w / 2, h / 2);
    ctx.beginPath();
    ctx.moveTo(x + radius, y);
    ctx.lineTo(x + w - radius, y);
    ctx.quadraticCurveTo(x + w, y, x + w, y + radius);
    ctx.lineTo(x + w, y + h - radius);
    ctx.quadraticCurveTo(x + w, y + h, x + w - radius, y + h);
    ctx.lineTo(x + radius, y + h);
    ctx.quadraticCurveTo(x, y + h, x, y + h - radius);
    ctx.lineTo(x, y + radius);
    ctx.quadraticCurveTo(x, y, x + radius, y);
    ctx.closePath();
}

async function exportCardPng(): Promise<void> {
    const isBanner = props.format === 'banner';
    const isCoaster = props.format === 'coaster';
    const W = isBanner ? 1440 : 1080;
    const H = isBanner ? 860 : isCoaster ? 1080 : 1540;

    const canvas = document.createElement('canvas');
    canvas.width = W;
    canvas.height = H;
    const ctx = canvas.getContext('2d');
    if (!ctx) return;

    const pal = themeColors.value;

    // Outer background
    ctx.fillStyle = pal.cardSurface;
    ctx.fillRect(0, 0, W, H);

    // Architectural Header Block
    const headerW = isBanner ? 580 : W;
    const headerH = isBanner ? H : isCoaster ? 250 : 410;
    const grad = ctx.createLinearGradient(0, 0, headerW, headerH);
    grad.addColorStop(0, pal.headerBg);
    grad.addColorStop(1, pal.headerBgEnd);
    ctx.fillStyle = grad;
    ctx.fillRect(0, 0, headerW, headerH);

    // Optional Cover Image Overlay
    if (coverUrl.value) {
        const covImg = await loadImageSafe(coverUrl.value);
        if (covImg) {
            ctx.save();
            ctx.beginPath();
            ctx.rect(0, 0, headerW, headerH);
            ctx.clip();
            ctx.globalAlpha = 0.28;
            const scale = Math.max(headerW / covImg.width, headerH / covImg.height);
            const dw = covImg.width * scale;
            const dh = covImg.height * scale;
            ctx.drawImage(covImg, (headerW - dw) / 2, (headerH - dh) / 2, dw, dh);
            ctx.restore();
        }
    }

    // Inner Ornamental Frame Border
    ctx.strokeStyle = pal.accent;
    ctx.lineWidth = 4;
    drawRoundedRect(ctx, 28, 28, W - 56, H - 56, 36);
    ctx.stroke();

    // Header Title + Monogram / Logo
    const hCenterX = isBanner ? headerW / 2 : W / 2;
    const badgeY = isBanner ? 220 : isCoaster ? 68 : 112;

    if (logoUrl.value) {
        const lg = await loadImageSafe(logoUrl.value);
        if (lg) {
            ctx.save();
            ctx.beginPath();
            ctx.arc(hCenterX, badgeY, 54, 0, Math.PI * 2);
            ctx.fillStyle = '#FFFFFF';
            ctx.fill();
            ctx.clip();
            ctx.drawImage(lg, hCenterX - 50, badgeY - 50, 100, 100);
            ctx.restore();
            ctx.strokeStyle = pal.accent;
            ctx.lineWidth = 4;
            ctx.beginPath();
            ctx.arc(hCenterX, badgeY, 56, 0, Math.PI * 2);
            ctx.stroke();
        }
    } else {
        ctx.fillStyle = pal.accent;
        ctx.beginPath();
        ctx.arc(hCenterX, badgeY, 46, 0, Math.PI * 2);
        ctx.fill();
        ctx.fillStyle = '#FFFFFF';
        ctx.font = 'bold 34px Georgia, serif';
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.fillText(initials.value, hCenterX, badgeY + 2);
    }

    ctx.fillStyle = pal.headerText;
    ctx.textAlign = 'center';
    ctx.textBaseline = 'alphabetic';
    ctx.font = `bold ${isCoaster ? 40 : 48}px Georgia, "Noto Sans Arabic", sans-serif`;
    ctx.fillText(restaurantName.value, hCenterX, badgeY + 106, headerW - 80);

    if (restaurantTagline.value && !isCoaster) {
        ctx.globalAlpha = 0.85;
        ctx.font = '500 24px "Plus Jakarta Sans", "Noto Sans Arabic", sans-serif';
        ctx.fillText(restaurantTagline.value.slice(0, 56), hCenterX, badgeY + 150, headerW - 90);
        ctx.globalAlpha = 1;
    }

    // Body Content Center
    const bodyX = isBanner ? headerW + (W - headerW) / 2 : W / 2;
    const labelY = isBanner ? 130 : headerH + (isCoaster ? 76 : 110);

    ctx.fillStyle = pal.bodyText;
    ctx.font = `bold ${isCoaster ? 34 : 42}px Georgia, "Noto Sans Arabic", sans-serif`;
    ctx.fillText(props.qr.label, bodyX, labelY, (isBanner ? W - headerW : W) - 100);

    if (props.qr.table) {
        const tableMeta = [
            props.qr.table.code,
            props.qr.table.zone,
            props.qr.table.capacity ? `${props.qr.table.capacity} ${t('qr_studio.table_seats')}` : null,
        ]
            .filter(Boolean)
            .join(' · ');
        ctx.fillStyle = pal.accent;
        ctx.font = 'bold 24px "Plus Jakarta Sans", monospace';
        ctx.fillText(tableMeta, bodyX, labelY + 46);
    }

    // Crisp White QR Pedestal
    const qrBoxSize = isBanner ? 400 : isCoaster ? 430 : 540;
    const qrX = bodyX - qrBoxSize / 2;
    const qrY = isBanner ? 215 : headerH + (isCoaster ? 150 : 210);

    ctx.save();
    ctx.fillStyle = '#FFFFFF';
    ctx.shadowColor = 'rgba(15, 23, 42, 0.14)';
    ctx.shadowBlur = 32;
    ctx.shadowOffsetY = 14;
    drawRoundedRect(ctx, qrX, qrY, qrBoxSize, qrBoxSize, 32);
    ctx.fill();
    ctx.restore();

    ctx.strokeStyle = pal.accent;
    ctx.lineWidth = 4;
    drawRoundedRect(ctx, qrX, qrY, qrBoxSize, qrBoxSize, 32);
    ctx.stroke();

    if (props.qr.svg_preview) {
        const qrImg = await loadImageSafe(svgDataUri(props.qr.svg_preview));
        if (qrImg) {
            const pad = 34;
            ctx.drawImage(qrImg, qrX + pad, qrY + pad, qrBoxSize - pad * 2, qrBoxSize - pad * 2);
        }
    }

    // Scan Prompt & Contact Footer
    const promptY = qrY + qrBoxSize + 64;
    ctx.fillStyle = pal.bodyText;
    ctx.font = '600 26px "Plus Jakarta Sans", "Noto Sans Arabic", sans-serif';
    ctx.fillText(t('qr.scan_prompt'), bodyX, promptY, (isBanner ? W - headerW : W) - 100);

    if (props.customNote?.trim()) {
        ctx.fillStyle = pal.accent;
        ctx.font = '600 22px "Plus Jakarta Sans", "Noto Sans Arabic", sans-serif';
        ctx.fillText(props.customNote.trim(), bodyX, promptY + 46, (isBanner ? W - headerW : W) - 120);
    }

    if (props.showContact && (contactAddress.value || props.restaurant?.phone) && !isCoaster) {
        const contactLine = [contactAddress.value, props.restaurant?.phone].filter(Boolean).join('  ·  ');
        ctx.fillStyle = pal.mutedText;
        ctx.font = '500 22px "Plus Jakarta Sans", "Noto Sans Arabic", sans-serif';
        ctx.fillText(contactLine, isBanner ? bodyX : W / 2, H - 72, (isBanner ? W - headerW : W) - 120);
    }

    const blob = await new Promise<Blob | null>((resolve) => canvas.toBlob(resolve, 'image/png'));
    if (!blob) return;

    const dlUrl = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = dlUrl;
    const safeSlug = (props.restaurant?.slug || 'restaurant').replace(/[^a-z0-9-_]/gi, '-');
    link.download = `qr-card-${safeSlug}-${props.qr.table?.code || props.qr.qr_type}.png`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    URL.revokeObjectURL(dlUrl);
}

defineExpose({ exportCardPng });
</script>

<template>
    <div
        :dir="isRtl ? 'rtl' : 'ltr'"
        data-qr-branded-card
        class="relative overflow-hidden shadow-2xl transition-all duration-300 select-none"
        :class="[
            format === 'banner'
                ? 'mx-auto grid w-full max-w-2xl grid-cols-1 rounded-3xl sm:grid-cols-12'
                : format === 'coaster'
                  ? 'mx-auto w-full max-w-[360px] rounded-[28px]'
                  : 'mx-auto w-full max-w-[390px] rounded-[32px]',
            compact ? 'text-[11px]' : '',
        ]"
        :style="{
            backgroundColor: themeColors.cardSurface,
            color: themeColors.bodyText,
            border: `2px solid ${themeColors.border}`,
        }"
    >
        <!-- Inner Architectural Hairline Frame -->
        <div
            class="pointer-events-none absolute inset-2.5 z-10 rounded-[22px] border"
            :style="{ borderColor: themeColors.border }"
        />

        <!-- Decorative Architectural Header / Cover Crest -->
        <header
            class="relative flex flex-col items-center justify-center overflow-hidden px-6 text-center"
            :class="
                format === 'banner'
                    ? 'py-8 sm:col-span-5'
                    : format === 'coaster'
                      ? 'pt-6 pb-5'
                      : 'pt-8 pb-7'
            "
            :style="{
                background: `linear-gradient(145deg, ${themeColors.headerBg} 0%, ${themeColors.headerBgEnd} 100%)`,
                color: themeColors.headerText,
            }"
        >
            <!-- Cover Banner Photography Background (Tinted cleanly for readability) -->
            <div
                v-if="coverUrl"
                class="pointer-events-none absolute inset-0 bg-cover bg-center opacity-30 mix-blend-luminosity"
                :style="{ backgroundImage: `url(${coverUrl})` }"
            />
            <div
                class="pointer-events-none absolute inset-0"
                :style="{
                    background: `radial-gradient(circle at 50% 0%, ${themeColors.accentSoft}, transparent 72%)`,
                }"
            />

            <!-- Geometric Architectural Frame Corner Ornaments -->
            <svg
                class="pointer-events-none absolute top-3.5 start-3.5 h-6 w-6 opacity-55"
                viewBox="0 0 24 24"
                fill="none"
                :style="{ color: themeColors.accent }"
            >
                <path d="M2 10V2h8" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
            </svg>
            <svg
                class="pointer-events-none absolute top-3.5 end-3.5 h-6 w-6 opacity-55"
                viewBox="0 0 24 24"
                fill="none"
                :style="{ color: themeColors.accent }"
            >
                <path d="M22 10V2h-8" stroke="currentColor" stroke-width="1.5" stroke-linecap="round" />
            </svg>

            <!-- Restaurant Emblem (Logo or Monogram Crest) -->
            <div
                class="relative z-10 flex h-14 w-14 items-center justify-center rounded-2xl border-2 shadow-lg"
                :style="{
                    borderColor: themeColors.accent,
                    backgroundColor: logoUrl ? '#FFFFFF' : themeColors.accentSoft,
                }"
            >
                <div
                    v-if="logoUrl"
                    role="img"
                    :aria-label="restaurantName"
                    class="h-12 w-12 rounded-xl bg-cover bg-center"
                    :style="{ backgroundImage: `url(${logoUrl})` }"
                />
                <span
                    v-else
                    class="text-lg font-extrabold tracking-tight"
                    :style="{ fontFamily: fontFamilyStyle, color: themeColors.headerText }"
                >
                    {{ initials }}
                </span>
            </div>

            <!-- Brand Name + Cuisine Tagline -->
            <h2
                class="relative z-10 mt-3 font-bold tracking-tight"
                :class="format === 'coaster' ? 'text-lg' : 'text-xl'"
                :style="{ fontFamily: fontFamilyStyle }"
            >
                {{ restaurantName }}
            </h2>

            <p
                v-if="restaurantTagline && format !== 'coaster'"
                class="relative z-10 mt-1 max-w-[260px] text-[11px] font-medium opacity-85"
            >
                {{ restaurantTagline }}
            </p>

            <!-- QR Type Capsule -->
            <span
                class="relative z-10 mt-3 inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-[10px] font-bold uppercase tracking-wider backdrop-blur-xs"
                :style="{
                    borderColor: themeColors.border,
                    backgroundColor: 'rgba(255,255,255,0.12)',
                    color: themeColors.headerText,
                }"
            >
                <component :is="qrTypeIcon" class="h-3 w-3" />
                <span>{{ t(`qr.type_${qr.qr_type}`) }}</span>
            </span>
        </header>

        <!-- Main Scannable QR & Table Spotlight -->
        <div
            class="relative flex flex-col items-center justify-between text-center"
            :class="
                format === 'banner'
                    ? 'p-6 sm:col-span-7'
                    : format === 'coaster'
                      ? 'px-5 pt-4 pb-5'
                      : 'px-6 pt-5 pb-6'
            "
        >
            <!-- QR Label & Table Identification -->
            <div class="w-full">
                <h3
                    class="font-bold tracking-tight"
                    :class="format === 'coaster' ? 'text-base' : 'text-lg'"
                    :style="{ fontFamily: fontFamilyStyle, color: themeColors.bodyText }"
                >
                    {{ qr.label }}
                </h3>

                <div class="mt-2 flex flex-wrap items-center justify-center gap-1.5">
                    <span
                        v-if="qr.table"
                        class="inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                        :style="{ backgroundColor: themeColors.badgeBg, color: themeColors.badgeText }"
                    >
                        <Armchair class="h-3 w-3" />
                        <span>{{ qr.table.code }}</span>
                        <span v-if="qr.table.zone">· {{ qr.table.zone }}</span>
                    </span>
                    <span
                        v-if="qr.table?.capacity"
                        class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                        :style="{ borderColor: themeColors.border, color: themeColors.mutedText }"
                    >
                        <Users class="h-3 w-3" />
                        {{ qr.table.capacity }} {{ t('qr_studio.table_seats') }}
                    </span>
                    <span
                        v-if="menuLabel"
                        class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-medium"
                        :style="{ borderColor: themeColors.border, color: themeColors.mutedText }"
                    >
                        <UtensilsCrossed class="h-3 w-3" />
                        {{ menuLabel }}
                    </span>
                </div>
            </div>

            <!-- Scannable QR Sanctuary with Viewfinder Corner Brackets -->
            <div class="relative my-4 inline-flex items-center justify-center p-2.5">
                <span
                    class="pointer-events-none absolute top-0 start-0 h-5 w-5 rounded-ss-xl border-t-[3px] border-s-[3px]"
                    :style="{ borderColor: themeColors.accent }"
                />
                <span
                    class="pointer-events-none absolute top-0 end-0 h-5 w-5 rounded-se-xl border-t-[3px] border-e-[3px]"
                    :style="{ borderColor: themeColors.accent }"
                />
                <span
                    class="pointer-events-none absolute bottom-0 start-0 h-5 w-5 rounded-es-xl border-b-[3px] border-s-[3px]"
                    :style="{ borderColor: themeColors.accent }"
                />
                <span
                    class="pointer-events-none absolute bottom-0 end-0 h-5 w-5 rounded-ee-xl border-b-[3px] border-e-[3px]"
                    :style="{ borderColor: themeColors.accent }"
                />

                <div
                    class="flex items-center justify-center rounded-2xl bg-white p-3 shadow-md ring-1 ring-slate-900/5"
                    :class="
                        format === 'coaster'
                            ? 'h-40 w-40'
                            : format === 'banner'
                              ? 'h-44 w-44'
                              : 'h-48 w-48'
                    "
                >
                    <img
                        v-if="qr.svg_preview"
                        :src="svgDataUri(qr.svg_preview)"
                        :alt="qr.label"
                        class="h-full w-full object-contain"
                    />
                </div>
            </div>

            <!-- Scan Prompt & 3-Step Micro Strip -->
            <div class="w-full space-y-2.5">
                <p
                    class="text-xs font-semibold leading-snug"
                    :style="{ color: themeColors.bodyText }"
                >
                    {{ t('qr.scan_prompt') }}
                </p>

                <div
                    v-if="showSteps && format !== 'coaster'"
                    class="grid grid-cols-3 gap-1.5 rounded-2xl border px-2 py-2 text-[10px] font-semibold"
                    :style="{
                        borderColor: themeColors.border,
                        backgroundColor: themeColors.accentSoft,
                        color: themeColors.bodyText,
                    }"
                >
                    <div class="flex flex-col items-center gap-1">
                        <Smartphone class="h-3.5 w-3.5" :style="{ color: themeColors.accent }" />
                        <span class="truncate">{{ t('qr_studio.step_scan') }}</span>
                    </div>
                    <div class="flex flex-col items-center gap-1">
                        <Box class="h-3.5 w-3.5" :style="{ color: themeColors.accent }" />
                        <span class="truncate">{{ t('qr_studio.step_browse') }}</span>
                    </div>
                    <div class="flex flex-col items-center gap-1">
                        <UtensilsCrossed class="h-3.5 w-3.5" :style="{ color: themeColors.accent }" />
                        <span class="truncate">{{ t('qr_studio.step_order') }}</span>
                    </div>
                </div>

                <!-- Optional Wi-Fi / Custom Welcome Note -->
                <div
                    v-if="customNote && customNote.trim()"
                    class="inline-flex max-w-full items-center gap-1.5 rounded-xl border border-dashed px-3 py-1.5 text-[11px] font-semibold"
                    :style="{ borderColor: themeColors.border, color: themeColors.badgeText }"
                >
                    <Wifi class="h-3.5 w-3.5 shrink-0" />
                    <span class="truncate">{{ customNote.trim() }}</span>
                </div>

                <!-- Restaurant Address, Phone & Brand Watermark Footer -->
                <footer
                    v-if="showContact && (contactAddress || restaurant?.phone || restaurant?.website)"
                    class="mt-2 flex flex-wrap items-center justify-center gap-x-3 gap-y-1 border-t pt-2.5 text-[10px]"
                    :style="{ borderColor: themeColors.border, color: themeColors.mutedText }"
                >
                    <span v-if="contactAddress" class="inline-flex items-center gap-1">
                        <MapPin class="h-3 w-3 shrink-0" :style="{ color: themeColors.accent }" />
                        {{ contactAddress }}
                    </span>
                    <span v-if="restaurant?.phone" class="inline-flex items-center gap-1 font-mono" dir="ltr">
                        <Phone class="h-3 w-3 shrink-0" :style="{ color: themeColors.accent }" />
                        {{ restaurant.phone }}
                    </span>
                    <span v-if="restaurant?.website" class="inline-flex items-center gap-1" dir="ltr">
                        <Globe class="h-3 w-3 shrink-0" :style="{ color: themeColors.accent }" />
                        {{ restaurant.website.replace(/^https?:\/\//, '') }}
                    </span>
                </footer>

                <div
                    v-if="!compact"
                    class="inline-flex items-center justify-center gap-1 pt-0.5 text-[9px] font-bold uppercase tracking-widest opacity-60"
                    :style="{ color: themeColors.mutedText }"
                >
                    <Sparkles class="h-2.5 w-2.5" :style="{ color: themeColors.accent }" />
                    <span>{{ t('qr_studio.powered_footer') }}</span>
                </div>
            </div>
        </div>
    </div>
</template>
