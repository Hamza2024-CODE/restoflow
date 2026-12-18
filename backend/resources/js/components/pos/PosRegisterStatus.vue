<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { Lock, Unlock } from 'lucide-vue-next';
import { formatPosMinor, type CashRegisterSessionRecord } from '@/services/posService';
import type { LocaleCode } from '@/types';

defineProps<{
    session: CashRegisterSessionRecord | null;
    currencyCode: string;
    currencyMinorUnit: number;
    darkMode: boolean;
}>();

const { t, locale } = useI18n();

function registerLabel(session: CashRegisterSessionRecord): string {
    const loc = locale.value as LocaleCode;
    const reg = session.cash_register;
    if (!reg) return '';
    return reg.name?.[loc] || reg.name?.en || reg.code;
}
</script>

<template>
    <div
        class="inline-flex items-center gap-2 rounded-xl border px-3 py-2 text-xs font-bold"
        :class="
            session
                ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-600 dark:text-emerald-300'
                : 'border-amber-500/40 bg-amber-500/10 text-amber-600 dark:text-amber-300'
        "
    >
        <Unlock v-if="session" class="h-3.5 w-3.5 shrink-0" />
        <Lock v-else class="h-3.5 w-3.5 shrink-0" />

        <template v-if="session">
            <span>{{ t('pos.register_open') }}: {{ registerLabel(session) || session.cash_register?.code }}</span>
            <span class="font-mono opacity-90">
                ({{ formatPosMinor(session.expected_cash_minor, currencyCode, currencyMinorUnit) }})
            </span>
        </template>
        <span v-else>{{ t('pos.register_closed') }}</span>
    </div>
</template>
