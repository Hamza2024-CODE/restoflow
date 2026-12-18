<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import PublicLayout from '@/components/PublicLayout.vue';
import { useScrollEffects } from '@/composables/useScrollEffects';

const { t } = useI18n();
const route = useRoute();
const legalRoot = ref<HTMLElement | null>(null);
useScrollEffects(legalRoot);
const isPrivacy = computed(() => route.path === '/privacy');
</script>

<template>
    <PublicLayout>
        <div ref="legalRoot" class="relative overflow-hidden">
            <div class="pointer-events-none absolute -top-20 start-1/3 h-80 w-80 rounded-full bg-blue-400/15 blur-3xl" />
            <section class="relative mx-auto max-w-4xl px-6 pt-28 pb-16 sm:px-10">
                <div class="ros-glass scroll-reveal rounded-3xl p-8 sm:p-10">
                    <h1 class="text-2xl font-bold text-(--ros-text-primary)">
                        {{ isPrivacy ? t('public.privacy_title') : t('public.terms_title') }}
                    </h1>
                    <div class="mt-6 space-y-4 text-sm leading-relaxed text-(--ros-text-secondary)">
                        <template v-if="isPrivacy">
                            <p>{{ t('public.privacy_p1') }}</p>
                            <p>{{ t('public.privacy_p2') }}</p>
                            <p>{{ t('public.privacy_p3') }}</p>
                        </template>
                        <template v-else>
                            <p>{{ t('public.terms_p1') }}</p>
                            <p>{{ t('public.terms_p2') }}</p>
                            <p>{{ t('public.terms_p3') }}</p>
                        </template>
                    </div>
                </div>
            </section>
        </div>
    </PublicLayout>
</template>
