<script setup lang="ts">
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { ChefHat, Clock, Maximize2, Minimize2, QrCode, Tv } from 'lucide-vue-next';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import { fetchPublicDisplay, type PublicDisplayPayload } from '@/services/signageService';
import { formatMoney, pickLocalized } from '@/services/invoiceService';

const route = useRoute();
const { t } = useI18n();
const payload = ref<PublicDisplayPayload | null>(null);
const loading = ref(true);
const errorMsg = ref('');
const activeSlideIdx = ref(0);
const clockText = ref('');
const isFullscreen = ref(false);

let rotateTimer: number | null = null;
let refreshTimer: number | null = null;
let clockTimer: number | null = null;

const isRtl = computed(() => (payload.value?.screen.locale || payload.value?.restaurant.default_locale || 'en') === 'ar');
const localeCode = computed(() => payload.value?.screen.locale || payload.value?.restaurant.default_locale || 'en');

const themeClasses = computed(() => {
    const preset = payload.value?.screen.theme_preset || 'dark_bistro';
    if (preset === 'clean_light') return 'bg-slate-50 text-slate-900';
    if (preset === 'warm_editorial') return 'bg-stone-950 text-stone-100';
    return 'bg-[#0F172A] text-white';
});

const visibleCategory = computed(() => {
    const cats = payload.value?.categories || [];
    if (cats.length === 0) return null;
    return cats[activeSlideIdx.value % cats.length];
});

const activePromo = computed(() => {
    const slides = payload.value?.slides || [];
    if (slides.length === 0) return null;
    return slides[activeSlideIdx.value % slides.length];
});

function updateClock(): void {
    clockText.value = new Date().toLocaleTimeString(localeCode.value, { hour: '2-digit', minute: '2-digit' });
}

async function sync(): Promise<void> {
    try {
        payload.value = await fetchPublicDisplay(String(route.params.token));
        errorMsg.value = '';
    } catch {
        errorMsg.value = 'Display screen unavailable or token revoked.';
    } finally {
        loading.value = false;
    }
}

async function toggleFullscreen(): Promise<void> {
    if (!document.fullscreenElement) {
        await document.documentElement.requestFullscreen?.();
        isFullscreen.value = true;
    } else {
        await document.exitFullscreen?.();
        isFullscreen.value = false;
    }
}

onMounted(async () => {
    updateClock();
    await sync();

    const slideMs = Math.max(3, payload.value?.screen.slide_duration_seconds || 8) * 1000;
    const refreshMs = Math.max(10, payload.value?.screen.refresh_interval_seconds || 30) * 1000;

    rotateTimer = window.setInterval(() => {
        activeSlideIdx.value += 1;
    }, slideMs);
    refreshTimer = window.setInterval(sync, refreshMs);
    clockTimer = window.setInterval(updateClock, 15000);
});

onUnmounted(() => {
    if (rotateTimer) clearInterval(rotateTimer);
    if (refreshTimer) clearInterval(refreshTimer);
    if (clockTimer) clearInterval(clockTimer);
});
</script>

<template>
    <div
        class="min-h-screen w-full transition-colors duration-500"
        :class="themeClasses"
        :dir="isRtl ? 'rtl' : 'ltr'"
    >
        <div v-if="loading" class="mx-auto max-w-[3840px] p-6 lg:p-10">
            <SkeletonLoader variant="detail" dark />
        </div>
        <div v-else-if="errorMsg || !payload" class="flex min-h-screen flex-col items-center justify-center gap-3 text-center">
            <Tv class="h-12 w-12 text-red-500" />
            <p class="text-xl font-bold">{{ errorMsg }}</p>
        </div>

        <div v-else class="mx-auto flex min-h-screen max-w-[3840px] flex-col justify-between gap-6 p-6 lg:p-10">
            <!-- Header Bar optimized for 1080p / 1440p / 4K readability -->
            <header class="flex flex-wrap items-center justify-between gap-4 border-b border-white/15 pb-5">
                <div class="flex items-center gap-4">
                    <span class="flex h-14 w-14 items-center justify-center rounded-2xl bg-(--ros-primary) text-white">
                        <Tv class="h-7 w-7" />
                    </span>
                    <div>
                        <h1 class="text-3xl font-extrabold tracking-tight lg:text-4xl">
                            {{ payload.restaurant.translations?.[localeCode]?.name || payload.restaurant.name }}
                        </h1>
                        <p class="font-mono text-sm opacity-75">
                            {{ payload.screen.name }} · {{ payload.screen.resolution_preset }}
                        </p>
                    </div>
                </div>

                <div class="flex items-center gap-4">
                    <div class="inline-flex items-center gap-2 rounded-2xl border border-white/15 bg-white/5 px-4 py-2 font-mono text-xl font-bold">
                        <Clock class="h-5 w-5 text-(--ros-info)" />
                        <span>{{ clockText }}</span>
                    </div>
                    <button
                        type="button"
                        class="rounded-2xl border border-white/20 bg-white/10 p-3 hover:bg-white/20"
                        :aria-label="t('common.fullscreen_enter', {}, { locale: localeCode })"
                        @click="toggleFullscreen"
                    >
                        <Minimize2 v-if="isFullscreen" class="h-6 w-6" />
                        <Maximize2 v-else class="h-6 w-6" />
                    </button>
                </div>
            </header>

            <!-- 16:9 Multi-column Menu & Promotional Spotlight -->
            <main class="grid flex-1 gap-8 lg:grid-cols-12 lg:items-stretch">
                <section v-if="visibleCategory" class="flex flex-col justify-between rounded-3xl border border-white/15 bg-white/5 p-6 lg:col-span-8">
                    <div>
                        <div class="flex items-center justify-between border-b border-white/10 pb-4">
                            <h2 class="text-2xl font-bold text-(--ros-primary) lg:text-3xl">
                                {{ pickLocalized(visibleCategory.name, localeCode) }}
                            </h2>
                            <span class="font-mono text-sm opacity-70">
                                {{ (activeSlideIdx % Math.max(1, payload.categories.length)) + 1 }} / {{ payload.categories.length }}
                            </span>
                        </div>

                        <div class="mt-6 grid gap-5 sm:grid-cols-2 xl:grid-cols-3">
                            <article
                                v-for="prod in visibleCategory.products.slice(0, 6)"
                                :key="prod.id"
                                class="overflow-hidden rounded-2xl border border-white/10 bg-slate-900/70"
                            >
                                <img :src="prod.image_url" :alt="pickLocalized(prod.name, localeCode)" class="aspect-video w-full object-cover" />
                                <div class="p-4">
                                    <div class="flex items-start justify-between gap-2">
                                        <h3 class="text-lg font-bold leading-snug lg:text-xl">
                                            {{ pickLocalized(prod.name, localeCode) }}
                                        </h3>
                                        <span v-if="payload.screen.show_prices" class="shrink-0 rounded-lg bg-(--ros-primary) px-2.5 py-1 font-mono text-base font-bold text-white">
                                            {{ formatMoney(prod.base_price_minor, payload.restaurant.currency_code, payload.restaurant.currency_minor_unit, localeCode) }}
                                        </span>
                                    </div>
                                    <p class="mt-2 line-clamp-2 text-sm opacity-75">
                                        {{ pickLocalized(prod.description, localeCode) }}
                                    </p>
                                </div>
                            </article>
                        </div>
                    </div>
                </section>

                <aside class="flex flex-col justify-between gap-6 lg:col-span-4">
                    <div class="overflow-hidden rounded-3xl border border-white/15 bg-white/5">
                        <img
                            :src="activePromo?.image_url || '/images/dish-mezze-feast.jpg'"
                            alt="Promotional Showcase"
                            class="aspect-video w-full object-cover"
                        />
                        <div class="p-6">
                            <h3 class="text-2xl font-bold">
                                {{ activePromo ? pickLocalized(activePromo.title, localeCode) : payload.restaurant.name }}
                            </h3>
                            <p v-if="activePromo?.subtitle" class="mt-2 text-base opacity-80">
                                {{ pickLocalized(activePromo.subtitle, localeCode) }}
                            </p>
                        </div>
                    </div>

                    <div v-if="payload.screen.show_qr_order_callout" class="flex items-center justify-between gap-4 rounded-3xl border border-blue-400/30 bg-(--ros-primary)/20 p-5">
                        <div>
                            <p class="text-lg font-bold">{{ t('signage.scan_qr_order', {}, { locale: localeCode }) }}</p>
                            <p class="font-mono text-xs opacity-80">{{ payload.restaurant.qr_path }}</p>
                        </div>
                        <QrCode class="h-12 w-12 shrink-0 text-blue-300" />
                    </div>
                </aside>
            </main>

            <!-- Live Kitchen Ready Orders Strip -->
            <footer
                v-if="payload.screen.show_kitchen_ready_strip && payload.kitchen_queue.length > 0"
                class="flex flex-wrap items-center gap-3 rounded-2xl border border-white/15 bg-white/5 px-5 py-3.5"
            >
                <span class="inline-flex items-center gap-2 font-bold text-(--ros-success)">
                    <ChefHat class="h-5 w-5" />
                    <span>{{ t('signage.live_orders', {}, { locale: localeCode }) }}</span>
                </span>
                <span
                    v-for="q in payload.kitchen_queue"
                    :key="q.order_number"
                    class="rounded-xl px-3 py-1 font-mono text-base font-bold"
                    :class="q.status === 'ready' ? 'bg-(--ros-success) text-white' : 'bg-(--ros-warning) text-slate-950'"
                >
                    #{{ q.order_number }} · {{ q.status.toUpperCase() }}
                </span>
            </footer>
        </div>
    </div>
</template>
