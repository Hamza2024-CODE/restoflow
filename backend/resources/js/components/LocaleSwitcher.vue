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
    <div class="inline-flex items-center gap-0.5 rounded-full border border-(--ros-border) bg-slate-50/90 p-1">
        <Globe class="ms-2 me-1 h-3.5 w-3.5 text-(--ros-text-secondary)" :stroke-width="1.8" />
        <button
            v-for="lang in languages"
            :key="lang.code"
            type="button"
            class="rounded-full px-2.5 py-1 text-[11px] font-semibold transition-all focus:outline-none focus-visible:ring-2 focus-visible:ring-(--ros-primary)"
            :class="locale === lang.code ? 'bg-(--ros-bg-dark) text-white shadow-xs' : 'text-(--ros-text-secondary) hover:text-(--ros-text-primary)'"
            @click="selectLocale(lang.code)"
        >
            {{ lang.label }}
        </button>
    </div>
</template>
