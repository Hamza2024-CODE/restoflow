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
    <header
        class="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3 lg:px-6"
        :class="darkMode ? 'border-slate-800 bg-slate-900 text-white' : 'border-(--ros-border) bg-white text-slate-900'"
    >
        <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-(--ros-primary) text-white">
                <ChefHat class="h-5 w-5" />
            </span>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <h1 class="text-base font-bold tracking-tight sm:text-lg">{{ t('kds.brand_title') }}</h1>
                    <span class="text-xs font-medium opacity-70">· {{ restaurantName }}</span>
                </div>
                <div class="mt-0.5 flex flex-wrap items-center gap-3 text-xs">
                    <span
                        class="inline-flex items-center gap-1.5 font-semibold"
                        :class="isOffline ? 'text-red-500' : isPaused ? 'text-amber-500' : 'text-emerald-500'"
                    >
                        <WifiOff v-if="isOffline" class="h-3.5 w-3.5" />
                        <Wifi v-else class="h-3.5 w-3.5" />
                        {{ isOffline ? t('kds.status_offline') : isPaused ? t('kds.status_paused') : `${t('kds.status_live')} (${pollSeconds}s)` }}
                    </span>
                    <span class="font-mono font-semibold opacity-75">{{ clockText }}</span>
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
                <RefreshCw class="h-3.5 w-3.5" :class="inFlight ? 'animate-spin' : ''" />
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
                <Minimize2 v-if="isFullscreen" class="h-3.5 w-3.5" />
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
</template>
