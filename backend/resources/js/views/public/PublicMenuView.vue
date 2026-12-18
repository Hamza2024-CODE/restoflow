<script setup lang="ts">
import { onMounted, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { AlertTriangle, ArrowLeft, Loader2 } from 'lucide-vue-next';
import LocaleSwitcher from '@/components/LocaleSwitcher.vue';
import MenuRenderer from '@/components/menu/MenuRenderer.vue';
import { applyDocumentLocale } from '@/i18n';
import { api } from '@/services/api';
import type { LocaleCode, PublicMenuPayload } from '@/types';

const route = useRoute();
const router = useRouter();
const { t, locale } = useI18n();

const payload = ref<PublicMenuPayload | null>(null);
const loading = ref(true);
const notFound = ref(false);

async function fetchPublicMenu(): Promise<void> {
    loading.value = true;
    notFound.value = false;
    const restaurantSlug = String(route.params.restaurantSlug || '');
    const menuSlug = route.params.menuSlug ? String(route.params.menuSlug) : '';
    const url = menuSlug
        ? `/public/menus/${encodeURIComponent(restaurantSlug)}/${encodeURIComponent(menuSlug)}`
        : `/public/menus/${encodeURIComponent(restaurantSlug)}`;

    try {
        const res = await api.get(url);
        const data: PublicMenuPayload = res.data.data;
        payload.value = data;

        const queryLang = route.query.lang as LocaleCode | undefined;
        if (queryLang && ['en', 'fr', 'ar'].includes(queryLang)) {
            locale.value = queryLang;
            applyDocumentLocale(queryLang);
        } else if (!localStorage.getItem('ros_locale') && data.menu.default_locale) {
            locale.value = data.menu.default_locale;
            applyDocumentLocale(data.menu.default_locale);
        }

        if (data.seo?.title) {
            document.title = data.seo.title;
        }
    } catch {
        payload.value = null;
        notFound.value = true;
    } finally {
        loading.value = false;
    }
}

function handleSwitchMenu(slug: string): void {
    const restaurantSlug = String(route.params.restaurantSlug || '');
    router.push({ name: 'public.menu', params: { restaurantSlug, menuSlug: slug } });
}

onMounted(fetchPublicMenu);
watch(() => [route.params.restaurantSlug, route.params.menuSlug], fetchPublicMenu);
</script>

<template>
    <div class="min-h-screen bg-(--ros-bg-light) text-(--ros-text-primary)">
        <div
            class="sticky top-0 z-20 flex items-center justify-between border-b border-(--ros-border) bg-(--ros-surface-light)/95 px-4 py-2.5 backdrop-blur-sm sm:px-6"
        >
            <RouterLink
                to="/"
                class="inline-flex items-center gap-1.5 text-xs font-semibold text-(--ros-text-secondary) hover:text-(--ros-text-primary)"
            >
                <ArrowLeft class="h-4 w-4 rtl:rotate-180" />
                {{ t('public_menu.back_home') }}
            </RouterLink>
            <LocaleSwitcher />
        </div>

        <div v-if="loading" class="flex min-h-[70vh] flex-col items-center justify-center gap-3 p-6">
            <Loader2 class="h-8 w-8 animate-spin text-(--ros-primary)" />
        </div>

        <div v-else-if="notFound || !payload" class="mx-auto flex min-h-[70vh] max-w-md flex-col items-center justify-center p-6 text-center">
            <div class="flex h-14 w-14 items-center justify-center rounded-2xl bg-red-500/10 text-red-600">
                <AlertTriangle class="h-7 w-7" />
            </div>
            <h1 class="mt-4 text-xl font-bold text-(--ros-text-primary)">{{ t('public_menu.not_found_title') }}</h1>
            <p class="mt-2 text-sm text-(--ros-text-secondary)">{{ t('public_menu.not_found_desc') }}</p>
            <RouterLink
                to="/"
                class="mt-6 rounded-xl bg-(--ros-primary) px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-(--ros-primary-hover)"
            >
                {{ t('public_menu.back_home') }}
            </RouterLink>
        </div>

        <MenuRenderer
            v-else
            :restaurant="payload.restaurant"
            :menu-name="payload.menu.name"
            :config="payload.menu.config"
            :categories="payload.categories"
            :locale="locale as LocaleCode"
            :available-menus="payload.available_menus"
            :active-menu-slug="payload.menu.slug"
            @switch-menu="handleSwitchMenu"
        />
    </div>
</template>
