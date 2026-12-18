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
                            <p>Restaurant OS processes restaurant owner, employee, and customer order records strictly within isolated tenant boundaries.</p>
                            <p>Public QR ordering collects only the contact fields required to fulfill and track your order. IP telemetry on QR scan logs is stored as a one-way cryptographic hash.</p>
                            <p>Payment card credentials are never stored in Restaurant OS databases; online checkouts delegate directly to verified payment providers.</p>
                        </template>
                        <template v-else>
                            <p>Each restaurant tenant is responsible for the accuracy of its published menu catalog, pricing, allergen disclosures, and tax registration identifiers.</p>
                            <p>Platform access is governed by active subscription status and compliance with security controls. Abuse, unauthorized cross-tenant probing, or automated scraping may result in account suspension.</p>
                            <p>Issued invoices remain immutable historical records for regulatory compliance.</p>
                        </template>
                    </div>
                </div>
            </section>
        </div>
    </PublicLayout>
</template>
