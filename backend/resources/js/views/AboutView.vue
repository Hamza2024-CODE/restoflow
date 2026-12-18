<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { Database, Globe, ShieldCheck } from 'lucide-vue-next';
import PublicLayout from '@/components/PublicLayout.vue';
import DeveloperProfileCard from '@/components/DeveloperProfileCard.vue';
import AppDownloadSection from '@/components/AppDownloadSection.vue';

const { t } = useI18n();
</script>

<template>
    <PublicLayout>
        <section class="mx-auto max-w-7xl px-4 pt-12 sm:px-6 lg:px-8">
            <h1 class="text-3xl font-bold tracking-tight text-(--ros-text-primary)">{{ t('public.about_title') }}</h1>
            <p class="mt-2 text-base text-(--ros-text-secondary)">{{ t('public.about_subtitle') }}</p>

            <div class="mt-8 grid gap-6 md:grid-cols-3">
                <div class="rounded-2xl border border-(--ros-border) bg-white p-6">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-(--ros-primary)">
                        <Database class="h-5 w-5" />
                    </span>
                    <h2 class="mt-4 text-base font-bold">Strict Tenant Architecture</h2>
                    <p class="mt-2 text-xs leading-relaxed text-(--ros-text-secondary)">
                        Every restaurant account owns isolated catalogs, orders, staff memberships, invoices, and analytics scoped by restaurant_id.
                    </p>
                </div>
                <div class="rounded-2xl border border-(--ros-border) bg-white p-6">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-50 text-(--ros-success)">
                        <ShieldCheck class="h-5 w-5" />
                    </span>
                    <h2 class="mt-4 text-base font-bold">Server-Side Integrity</h2>
                    <p class="mt-2 text-xs leading-relaxed text-(--ros-text-secondary)">
                        Pricing, taxes, discounts, order state machines, and payment verifications execute strictly inside database transactions.
                    </p>
                </div>
                <div class="rounded-2xl border border-(--ros-border) bg-white p-6">
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-cyan-50 text-(--ros-info)">
                        <Globe class="h-5 w-5" />
                    </span>
                    <h2 class="mt-4 text-base font-bold">Built for AR / FR / EN</h2>
                    <p class="mt-2 text-xs leading-relaxed text-(--ros-text-secondary)">
                        Full right-to-left Arabic typography and logical layouts alongside French and English across web and Android apps.
                    </p>
                </div>
            </div>
        </section>

        <DeveloperProfileCard />
        <AppDownloadSection />
    </PublicLayout>
</template>
