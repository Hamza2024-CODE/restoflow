<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { ArrowLeft, Calculator, ChefHat, History, Maximize2, Minimize2, Moon, RotateCcw, Sun, Vault } from 'lucide-vue-next';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import PosRegisterStatus from '@/components/pos/PosRegisterStatus.vue';
import { useFullscreen } from '@/composables/useFullscreen';
import { useAuthStore } from '@/stores/auth';
import type { CashRegisterSessionRecord } from '@/services/posService';

defineProps<{
    darkMode: boolean;
    activeSession?: CashRegisterSessionRecord | null;
    currencyCode?: string;
    currencyMinorUnit?: number;
}>();

const emit = defineEmits<{
    (e: 'toggle-theme'): void;
}>();

const { t } = useI18n();
const route = useRoute();
const auth = useAuthStore();
const { isFullscreen, toggleFullscreen } = useFullscreen();

const canViewManager = computed(() => auth.tenantPermissions.includes('restaurant.dashboard.view'));
const canViewKitchen = computed(() =>
    auth.tenantPermissions.includes('kitchen.view') ||
    auth.tenantPermissions.includes('kitchen.orders.view') ||
    auth.tenantPermissions.includes('kitchen.manage')
);
const canViewRegisters = computed(() =>
    auth.tenantPermissions.includes('pos.registers.view') || auth.tenantPermissions.includes('pos.registers.manage')
);
const canViewRefunds = computed(() =>
    auth.tenantPermissions.includes('pos.refunds.create') || auth.tenantPermissions.includes('pos.refunds.approve')
);
</script>

<template>
    <div class="px-3 pt-3 lg:px-6 print:hidden">
        <header
            class="flex flex-wrap items-center justify-between gap-3 rounded-3xl border px-4 py-3 shadow-lg transition-colors lg:px-6"
            :class="
                darkMode
                    ? 'border-white/10 bg-slate-900/95 text-white shadow-slate-950/50 backdrop-blur-md'
                    : 'border-(--ros-border) bg-white/95 text-slate-900 shadow-slate-200/60 backdrop-blur-md'
            "
        >
            <div class="flex flex-wrap items-center gap-3.5">
                <span class="flex h-11 w-11 items-center justify-center rounded-2xl bg-gradient-to-br from-blue-600 to-teal-500 text-white shadow-md shadow-blue-600/25">
                    <Calculator class="h-5.5 w-5.5" />
                </span>
                <div>
                    <h1 class="text-base font-extrabold tracking-tight sm:text-lg">{{ t('pos.brand_title') }}</h1>
                    <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs">
                        <RouterLink
                            to="/restaurant/pos"
                            class="inline-flex items-center gap-1 rounded-xl px-3 py-1 font-bold transition"
                            :class="route.path === '/restaurant/pos' ? 'bg-(--ros-primary) text-white shadow-xs' : 'opacity-75 hover:opacity-100'"
                        >
                            <Calculator class="h-3.5 w-3.5" />
                            <span>{{ t('pos.nav_terminal') }}</span>
                        </RouterLink>

                        <RouterLink
                            v-if="canViewRegisters"
                            to="/restaurant/pos/registers"
                            class="inline-flex items-center gap-1 rounded-xl px-3 py-1 font-bold transition"
                            :class="route.path.startsWith('/restaurant/pos/registers') || route.path.startsWith('/restaurant/pos/shifts') ? 'bg-(--ros-primary) text-white shadow-xs' : 'opacity-75 hover:opacity-100'"
                        >
                            <Vault class="h-3.5 w-3.5" />
                            <span>{{ t('pos.nav_registers') }}</span>
                        </RouterLink>

                        <RouterLink
                            to="/restaurant/pos/orders"
                            class="inline-flex items-center gap-1 rounded-xl px-3 py-1 font-bold transition"
                            :class="route.path.startsWith('/restaurant/pos/orders') ? 'bg-(--ros-primary) text-white shadow-xs' : 'opacity-75 hover:opacity-100'"
                        >
                            <History class="h-3.5 w-3.5" />
                            <span>{{ t('pos.nav_history') }}</span>
                        </RouterLink>

                        <RouterLink
                            v-if="canViewRefunds"
                            to="/restaurant/pos/refunds"
                            class="inline-flex items-center gap-1 rounded-xl px-3 py-1 font-bold transition"
                            :class="route.path.startsWith('/restaurant/pos/refunds') ? 'bg-(--ros-primary) text-white shadow-xs' : 'opacity-75 hover:opacity-100'"
                        >
                            <RotateCcw class="h-3.5 w-3.5" />
                            <span>{{ t('pos.nav_refunds') }}</span>
                        </RouterLink>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <PosRegisterStatus
                    v-if="activeSession !== undefined"
                    :session="activeSession"
                    :currency-code="currencyCode || 'DZD'"
                    :currency-minor-unit="currencyMinorUnit ?? 2"
                    :dark-mode="darkMode"
                />

                <RouterLink
                    v-if="canViewKitchen"
                    to="/restaurant/kitchen"
                    class="inline-flex items-center gap-1.5 rounded-xl bg-amber-500/15 px-3 py-2 text-xs font-bold text-amber-600 transition hover:bg-amber-500 hover:text-slate-950 dark:text-amber-300"
                >
                    <ChefHat class="h-3.5 w-3.5" />
                    <span class="hidden md:inline">{{ t('pos.open_kds') }}</span>
                </RouterLink>

                <button
                    type="button"
                    data-fullscreen-toggle
                    :aria-label="isFullscreen ? t('common.fullscreen_exit') : t('common.fullscreen_enter')"
                    :title="isFullscreen ? t('common.fullscreen_exit') : t('common.fullscreen_enter')"
                    class="inline-flex items-center gap-1.5 rounded-xl border px-2.5 py-2 text-xs font-semibold transition"
                    :class="darkMode ? 'border-slate-700 bg-slate-800 text-slate-200 hover:border-teal-400' : 'border-(--ros-border) bg-white text-slate-700 hover:border-(--ros-primary)'"
                    @click="toggleFullscreen"
                >
                    <Minimize2 v-if="isFullscreen" class="h-3.5 w-3.5 text-teal-500" />
                    <Maximize2 v-else class="h-3.5 w-3.5 text-(--ros-primary)" />
                </button>

                <button
                    type="button"
                    :aria-label="darkMode ? t('rest.theme_light') : t('rest.theme_dark')"
                    class="inline-flex items-center justify-center rounded-xl border p-2 transition"
                    :class="darkMode ? 'border-slate-700 bg-slate-800 text-amber-300' : 'border-(--ros-border) bg-white text-slate-700'"
                    @click="emit('toggle-theme')"
                >
                    <Sun v-if="darkMode" class="h-4 w-4" />
                    <Moon v-else class="h-4 w-4" />
                </button>

                <LocaleSwitcher />

                <RouterLink
                    v-if="canViewManager"
                    to="/app"
                    class="inline-flex items-center gap-1 rounded-xl border px-3 py-2 text-xs font-semibold transition"
                    :class="darkMode ? 'border-slate-700 bg-slate-800 text-slate-200 hover:bg-slate-700' : 'border-(--ros-border) bg-white text-slate-700 hover:bg-slate-50'"
                >
                    <ArrowLeft class="h-3.5 w-3.5 rtl:rotate-180" />
                    <span class="hidden sm:inline">{{ t('pos.nav_manager') }}</span>
                </RouterLink>
            </div>
        </header>
    </div>
</template>
