<script setup lang="ts">
import { Globe } from 'lucide-vue-next';
import { useI18n } from 'vue-i18n';
import { applyDocumentLocale } from '@/i18n';
import type { LocaleCode } from '@/types';

const { locale } = useI18n();

const languages: Array<{ code: LocaleCode; label: string }> = [
    { code: 'en', label: 'EN' },
    { code: 'fr', label: 'FR' },
    { code: 'ar', label: 'AR' },
];

function selectLocale(code: LocaleCode): void {
    locale.value = code;
    applyDocumentLocale(code);
}
</script>

<template>
    <div class="inline-flex items-center gap-1 rounded-lg border border-zinc-200 bg-white p-1 shadow-2xs">
        <Globe class="ms-1.5 me-1 h-4 w-4 text-zinc-500" :stroke-width="1.75" />
        <button
            v-for="lang in languages"
            :key="lang.code"
            type="button"
            class="rounded-md px-2 py-1 text-xs font-medium transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-600"
            :class="locale === lang.code ? 'bg-zinc-900 text-white' : 'text-zinc-600 hover:bg-zinc-100 hover:text-zinc-900'"
            @click="selectLocale(lang.code)"
        >
            {{ lang.label }}
        </button>
    </div>
</template>
