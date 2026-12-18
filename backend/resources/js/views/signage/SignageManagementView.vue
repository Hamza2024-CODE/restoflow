<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { ExternalLink, Monitor, Plus, RefreshCw, Sparkles, Tv } from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import {
    addSignageSlide,
    createSignageScreen,
    listSignageScreens,
    rotateSignageToken,
    type SignageResolution,
    type SignageScreenRecord,
    type SignageTheme,
    type SignageTransition,
} from '@/services/signageService';

const { t } = useI18n();
const screens = ref<SignageScreenRecord[]>([]);
const loading = ref(true);
const creating = ref(false);
const errorMsg = ref('');

const form = reactive({
    name: '',
    code: '',
    resolution_preset: '3840x2160' as SignageResolution,
    theme_preset: 'dark_bistro' as SignageTheme,
    transition_style: 'fade' as SignageTransition,
    slide_duration_seconds: 8,
    show_kitchen_ready_strip: true,
});

const promoSlideTitle = reactive<Record<string, string>>({});

async function load(): Promise<void> {
    loading.value = true;
    errorMsg.value = '';
    try {
        screens.value = await listSignageScreens();
    } catch {
        errorMsg.value = 'Unable to load signage displays.';
    } finally {
        loading.value = false;
    }
}

async function handleCreate(): Promise<void> {
    creating.value = true;
    errorMsg.value = '';
    try {
        await createSignageScreen({ ...form });
        form.name = '';
        form.code = '';
        await load();
    } catch (err: unknown) {
        const msg = (err as { response?: { data?: { message?: string } } })?.response?.data?.message;
        errorMsg.value = msg || 'Unable to create signage screen.';
    } finally {
        creating.value = false;
    }
}

async function handleRotate(uuid: string): Promise<void> {
    await rotateSignageToken(uuid);
    await load();
}

async function handleAddSlide(screen: SignageScreenRecord): Promise<void> {
    const title = (promoSlideTitle[screen.uuid] || '').trim();
    if (!title) return;
    await addSignageSlide(screen.uuid, {
        slide_type: 'promo_banner',
        title: { en: title, fr: title, ar: title },
        image_url: '/images/signage-tv-preview.png',
    });
    promoSlideTitle[screen.uuid] = '';
    await load();
}

onMounted(load);
</script>

<template>
    <RestaurantLayout v-slot="{ darkTheme }">
        <div class="space-y-6">
            <div>
                <h1 class="flex items-center gap-2.5 text-2xl font-bold" :class="darkTheme ? 'text-white' : 'text-(--ros-text-primary)'">
                    <Tv class="h-6 w-6 text-(--ros-primary)" />
                    {{ t('signage.title') }}
                </h1>
                <p class="mt-1 text-sm text-(--ros-text-secondary)">{{ t('signage.subtitle') }}</p>
            </div>

            <form class="grid gap-4 rounded-3xl p-5 sm:grid-cols-2 lg:grid-cols-5" :class="darkTheme ? 'border border-slate-800 bg-slate-900/90' : 'ros-glass'" @submit.prevent="handleCreate">
                <input v-model="form.name" type="text" required :placeholder="t('signage.screen_name')" class="rounded-xl border border-(--ros-border) px-3 py-2 text-sm" :class="darkTheme ? 'border-slate-700 bg-slate-950 text-slate-100' : 'bg-white'" />
                <input v-model="form.code" type="text" required :placeholder="t('signage.screen_code')" class="rounded-xl border border-(--ros-border) px-3 py-2 font-mono text-sm uppercase" :class="darkTheme ? 'border-slate-700 bg-slate-950 text-slate-100' : 'bg-white'" />
                <select v-model="form.resolution_preset" class="rounded-xl border border-(--ros-border) px-3 py-2 text-sm" :class="darkTheme ? 'border-slate-700 bg-slate-950 text-slate-100' : 'bg-white'">
                    <option value="1920x1080">{{ t('signage.res_fhd') }}</option>
                    <option value="2560x1440">{{ t('signage.res_qhd') }}</option>
                    <option value="3840x2160">{{ t('signage.res_4k') }}</option>
                </select>
                <select v-model="form.theme_preset" class="rounded-xl border border-(--ros-border) px-3 py-2 text-sm" :class="darkTheme ? 'border-slate-700 bg-slate-950 text-slate-100' : 'bg-white'">
                    <option value="dark_bistro">{{ t('signage.theme_dark_bistro') }}</option>
                    <option value="warm_editorial">{{ t('signage.theme_warm') }}</option>
                    <option value="clean_light">{{ t('signage.theme_clean') }}</option>
                    <option value="high_contrast_kds">{{ t('signage.theme_kds') }}</option>
                </select>
                <button
                    type="submit"
                    :disabled="creating"
                    class="inline-flex items-center justify-center gap-2 rounded-xl bg-(--ros-primary) px-4 py-2 text-sm font-semibold text-white hover:opacity-90 disabled:opacity-50"
                >
                    <Plus class="h-4 w-4" />
                    {{ t('signage.add_screen') }}
                </button>
            </form>

            <p v-if="errorMsg" class="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700">{{ errorMsg }}</p>

            <SkeletonLoader v-if="loading" variant="cards" :columns="2" :count="2" :dark="darkTheme" />
            <div v-else-if="screens.length === 0" class="rounded-3xl p-8 text-center text-sm text-(--ros-text-secondary)" :class="darkTheme ? 'border border-slate-800 bg-slate-900/90' : 'ros-glass'">
                {{ t('signage.empty') }}
            </div>

            <div v-else class="grid gap-5 md:grid-cols-2">
                <article
                    v-for="scr in screens"
                    :key="scr.uuid"
                    class="rounded-3xl p-5 space-y-4"
                    :class="darkTheme ? 'border border-slate-800 bg-slate-900/90' : 'ros-glass'"
                >
                    <div class="flex items-start justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-(--ros-primary)">
                                <Monitor class="h-5 w-5" />
                            </span>
                            <div>
                                <h2 class="text-base font-bold" :class="darkTheme ? 'text-white' : 'text-(--ros-text-primary)'">{{ scr.name }}</h2>
                                <p class="font-mono text-xs text-(--ros-text-secondary)">
                                    {{ scr.code }} · {{ scr.resolution_preset }} · {{ scr.theme_preset }}
                                </p>
                            </div>
                        </div>
                        <RouterLink
                            :to="`/display/${scr.public_token}`"
                            target="_blank"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-(--ros-bg-dark) px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-800"
                        >
                            <ExternalLink class="h-3.5 w-3.5" />
                            {{ t('signage.launch_tv') }}
                        </RouterLink>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 rounded-xl px-3.5 py-2.5 text-xs" :class="darkTheme ? 'bg-slate-800/80' : 'bg-(--ros-bg-light)'">
                        <span class="truncate font-mono text-(--ros-text-secondary)">/display/{{ scr.public_token }}</span>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 font-semibold text-(--ros-primary) hover:underline"
                            @click="handleRotate(scr.uuid)"
                        >
                            <RefreshCw class="h-3.5 w-3.5" />
                            {{ t('signage.rotate_token') }}
                        </button>
                    </div>

                    <div class="flex gap-2">
                        <input
                            v-model="promoSlideTitle[scr.uuid]"
                            type="text"
                            :placeholder="t('signage.promo_placeholder')"
                            class="flex-1 rounded-xl border border-(--ros-border) px-3 py-2 text-xs"
                            :class="darkTheme ? 'border-slate-700 bg-slate-950 text-slate-100' : 'bg-white'"
                        />
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 rounded-xl border border-(--ros-border) px-3 py-2 text-xs font-semibold hover:border-(--ros-primary)"
                            @click="handleAddSlide(scr)"
                        >
                            <Sparkles class="h-3.5 w-3.5 text-(--ros-primary)" />
                            {{ t('signage.add_slide') }}
                        </button>
                    </div>
                </article>
            </div>
        </div>
    </RestaurantLayout>
</template>
