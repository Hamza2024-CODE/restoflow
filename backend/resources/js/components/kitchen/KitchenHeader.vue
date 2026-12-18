<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { RouterLink } from 'vue-router';
import { useI18n } from 'vue-i18n';
import {
    ArrowLeft,
    ChefHat,
    Columns3,
    Maximize2,
    Minimize2,
    Moon,
    RefreshCw,
    Store,
    Sun,
    Wifi,
    WifiOff,
} from 'lucide-vue-next';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import KitchenSoundControl from '@/components/kitchen/KitchenSoundControl.vue';

defineProps<{
    restaurantName: string;
    isOffline: boolean;
    isPaused: boolean;
    inFlight: boolean;
    pollSeconds: number;
    darkMode: boolean;
    density: 'comfortable' | 'compact';
    isFullscreen: boolean;
    fullscreenSupported: boolean;
    soundEnabled: boolean;
    audioUnlocked: boolean;
    audioSupported: boolean;
    canReturnToManager: boolean;
    canOpenPos?: boolean;
}>();

const emit = defineEmits<{
    (e: 'toggle-sound'): void;
    (e: 'toggle-theme'): void;
    (e: 'toggle-density'): void;
    (e: 'toggle-fullscreen'): void;
    (e: 'refresh-now'): void;
}>();

const { t } = useI18n();
const clockText = ref('');
let clockTimer: number | null = null;

function syncClock(): void {
    clockText.value = new Date().toLocaleTimeString([], { hour: '2-digit', minute: '2-digit', second: '2-digit' });
}

onMounted(() => {
    syncClock();
    clockTimer = window.setInterval(syncClock, 1000);
});

onBeforeUnmount(() => {
    if (clockTimer !== null) window.clearInterval(clockTimer);
});
</script>

<template>
    <div class="px-3 pt-3 lg:px-5">
        <header
            class="flex flex-wrap items-center justify-between gap-3 rounded-3xl border px-4 py-3 shadow-lg transition-colors lg:px-6"
            :class="
                darkMode
                    ? 'border-white/10 bg-slate-900/95 text-white shadow-slate-950/50 backdrop-blur-md'
                    : 'border-(--ros-border) bg-white/95 text-slate-900 shadow-slate-200/60 backdrop-blur-md'
            "
        >
            <div class="flex items-center gap-3.5">
                <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-600 to-cyan-500 text-white shadow-md shadow-blue-600/25">
                    <ChefHat class="h-5.5 w-5.5" />
                </span>
                <div>
                    <div class="flex flex-wrap items-center gap-2">
                        <h1 class="text-base font-extrabold tracking-tight sm:text-lg">{{ t('kds.brand_title') }}</h1>
                        <span
                            class="rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                            :class="darkMode ? 'bg-white/10 text-teal-300' : 'bg-blue-50 text-(--ros-primary)'"
                        >
                            {{ restaurantName }}
                        </span>
                    </div>
                    <div class="mt-0.5 flex flex-wrap items-center gap-3 text-xs">
                        <span
                            class="inline-flex items-center gap-1.5 font-semibold"
                            :class="isOffline ? 'text-red-500' : isPaused ? 'text-amber-500' : 'text-emerald-500'"
                        >
                            <span
                                v-if="!isOffline && !isPaused"
                                class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"
                            />
                            <WifiOff v-if="isOffline" class="h-3.5 w-3.5" />
                            <Wifi v-else class="h-3.5 w-3.5" />
                            {{ isOffline ? t('kds.status_offline') : isPaused ? t('kds.status_paused') : `${t('kds.status_live')} (${pollSeconds}s)` }}
                        </span>
                        <span class="rounded-md px-2 py-0.5 font-mono text-[11px] font-bold tabular-nums opacity-80" :class="darkMode ? 'bg-slate-800' : 'bg-slate-100'">
                            {{ clockText }}
                        </span>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-semibold transition"
                    :class="darkMode ? 'border-slate-700 bg-slate-800 text-slate-200 hover:bg-slate-700' : 'border-(--ros-border) bg-white text-slate-700 hover:bg-slate-50'"
                    @click="emit('refresh-now')"
                >
                    <RefreshCw class="h-3.5 w-3.5" :class="inFlight ? 'animate-spin text-cyan-400' : ''" />
                    <span class="hidden sm:inline">{{ t('kds.refresh_now') }}</span>
                </button>

                <KitchenSoundControl
                    :sound-enabled="soundEnabled"
                    :audio-unlocked="audioUnlocked"
                    :audio-supported="audioSupported"
                    :dark-mode="darkMode"
                    @toggle="emit('toggle-sound')"
                />

                <button
                    type="button"
                    class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-semibold transition"
                    :class="darkMode ? 'border-slate-700 bg-slate-800 text-slate-200 hover:bg-slate-700' : 'border-(--ros-border) bg-white text-slate-700 hover:bg-slate-50'"
                    @click="emit('toggle-density')"
                >
                    <Columns3 class="h-3.5 w-3.5" />
                    <span class="hidden md:inline">{{ density === 'compact' ? t('kds.density_compact') : t('kds.density_comfortable') }}</span>
                </button>

                <button
                    type="button"
                    :title="fullscreenSupported ? (isFullscreen ? t('kds.fullscreen_exit') : t('kds.fullscreen_enter')) : t('kds.fullscreen_unsupported')"
                    class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-semibold transition"
                    :class="darkMode ? 'border-slate-700 bg-slate-800 text-slate-200 hover:bg-slate-700' : 'border-(--ros-border) bg-white text-slate-700 hover:bg-slate-50'"
                    @click="emit('toggle-fullscreen')"
                >
                    <Minimize2 v-if="isFullscreen" class="h-3.5 w-3.5 text-teal-400" />
                    <Maximize2 v-else class="h-3.5 w-3.5" />
                    <span class="hidden lg:inline">{{ isFullscreen ? t('kds.fullscreen_exit') : t('kds.fullscreen_enter') }}</span>
                </button>

                <button
                    type="button"
                    :aria-label="darkMode ? t('rest.theme_light') : t('rest.theme_dark')"
                    class="inline-flex items-center justify-center rounded-xl border p-2 transition"
                    :class="darkMode ? 'border-slate-700 bg-slate-800 text-amber-300 hover:bg-slate-700' : 'border-(--ros-border) bg-white text-slate-700 hover:bg-slate-50'"
                    @click="emit('toggle-theme')"
                >
                    <Sun v-if="darkMode" class="h-4 w-4" />
                    <Moon v-else class="h-4 w-4" />
                </button>

                <LocaleSwitcher />

                <RouterLink
                    v-if="canOpenPos"
                    to="/restaurant/pos"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3 py-2 text-xs font-bold text-white transition hover:bg-emerald-500"
                >
                    <Store class="h-3.5 w-3.5" />
                    <span class="hidden sm:inline">{{ t('kds.open_pos') }}</span>
                </RouterLink>

                <RouterLink
                    v-if="canReturnToManager"
                    to="/app"
                    class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-semibold transition"
                    :class="darkMode ? 'border-slate-700 bg-slate-800 text-slate-200 hover:bg-slate-700' : 'border-(--ros-border) bg-white text-slate-700 hover:bg-slate-50'"
                >
                    <ArrowLeft class="h-3.5 w-3.5 rtl:rotate-180" />
                    <span class="hidden sm:inline">{{ t('kds.exit_kds') }}</span>
                </RouterLink>
            </div>
        </header>
    </div>
</template>
