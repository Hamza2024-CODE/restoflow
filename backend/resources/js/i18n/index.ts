import { createI18n } from 'vue-i18n';
import type { LocaleCode } from '@/types';
import en from '@/locales/en.json';
import fr from '@/locales/fr.json';
import ar from '@/locales/ar.json';

const STORAGE_KEY = 'ros_locale';
const SUPPORTED_LOCALES: LocaleCode[] = ['en', 'fr', 'ar'];

function resolveInitialLocale(): LocaleCode {
    const saved = localStorage.getItem(STORAGE_KEY) as LocaleCode | null;
    if (saved && SUPPORTED_LOCALES.includes(saved)) {
        return saved;
    }

    const docLang = document.documentElement.lang as LocaleCode;
    return SUPPORTED_LOCALES.includes(docLang) ? docLang : 'en';
}

export function applyDocumentLocale(locale: LocaleCode): void {
    localStorage.setItem(STORAGE_KEY, locale);
    document.documentElement.lang = locale;
    document.documentElement.dir = locale === 'ar' ? 'rtl' : 'ltr';
}

const initialLocale = resolveInitialLocale();
applyDocumentLocale(initialLocale);

export const i18n = createI18n({
    legacy: false,
    locale: initialLocale,
    fallbackLocale: 'en',
    messages: { en, fr, ar },
});
