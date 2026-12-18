<script setup lang="ts">
import { computed } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { ArrowLeft, Calculator, History, Moon, RotateCcw, Sun, Vault } from 'lucide-vue-next';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import PosRegisterStatus from '@/components/pos/PosRegisterStatus.vue';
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

const canViewManager = computed(() => auth.tenantPermissions.includes('restaurant.dashboard.view'));
const canViewRegisters = computed(() =>
    auth.tenantPermissions.includes('pos.registers.view') || auth.tenantPermissions.includes('pos.registers.manage')
);
const canViewRefunds = computed(() =>
    auth.tenantPermissions.includes('pos.refunds.create') || auth.tenantPermissions.includes('pos.refunds.approve')
);
</script>

<template>
    <header
        class="flex flex-wrap items-center justify-between gap-3 border-b px-4 py-3 lg:px-6 print:hidden"
        :class="darkMode ? 'border-slate-800 bg-slate-900 text-white' : 'border-(--ros-border) bg-white text-slate-900'"
    >
        <div class="flex flex-wrap items-center gap-3">
            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-(--ros-primary) text-white">
                <Calculator class="h-5 w-5" />
            </span>
            <div>
                <h1 class="text-base font-extrabold tracking-tight">{{ t('pos.brand_title') }}</h1>
                <div class="mt-1 flex flex-wrap items-center gap-1.5 text-xs">
                    <RouterLink
                        to="/restaurant/pos"
                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 font-bold transition"
                        :class="route.path === '/restaurant/pos' ? 'bg-(--ros-primary) text-white' : 'opacity-75 hover:opacity-100'"
                    >
                        <Calculator class="h-3.5 w-3.5" />
                        <span>{{ t('pos.nav_terminal') }}</span>
                    </RouterLink>

                    <RouterLink
                        v-if="canViewRegisters"
                        to="/restaurant/pos/registers"
                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 font-bold transition"
                        :class="route.path.startsWith('/restaurant/pos/registers') || route.path.startsWith('/restaurant/pos/shifts') ? 'bg-(--ros-primary) text-white' : 'opacity-75 hover:opacity-100'"
                    >
                        <Vault class="h-3.5 w-3.5" />
                        <span>{{ t('pos.nav_registers') }}</span>
                    </RouterLink>

                    <RouterLink
                        to="/restaurant/pos/orders"
                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 font-bold transition"
                        :class="route.path.startsWith('/restaurant/pos/orders') ? 'bg-(--ros-primary) text-white' : 'opacity-75 hover:opacity-100'"
                    >
                        <History class="h-3.5 w-3.5" />
                        <span>{{ t('pos.nav_history') }}</span>
                    </RouterLink>

                    <RouterLink
                        v-if="canViewRefunds"
                        to="/restaurant/pos/refunds"
                        class="inline-flex items-center gap-1 rounded-lg px-2.5 py-1 font-bold transition"
                        :class="route.path.startsWith('/restaurant/pos/refunds') ? 'bg-(--ros-primary) text-white' : 'opacity-75 hover:opacity-100'"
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
                class="inline-flex items-center gap-1 rounded-xl border px-3 py-2 text-xs font-semibold"
                :class="darkMode ? 'border-slate-700 bg-slate-800 text-slate-200' : 'border-(--ros-border) bg-white text-slate-700'"
            >
                <ArrowLeft class="h-3.5 w-3.5 rtl:rotate-180" />
                <span class="hidden sm:inline">{{ t('pos.nav_manager') }}</span>
            </RouterLink>
        </div>
    </header>
</template>
