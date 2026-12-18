<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { BarChart3, ChefHat, Layers, Lock, Monitor, QrCode, Receipt, Smartphone } from 'lucide-vue-next';
import PublicLayout from '@/components/PublicLayout.vue';

const { t } = useI18n();

const modules = [
    { icon: Layers, title: 'MENU STUDIO', desc: 'Drag-and-drop visual designer with validated theme schemas, drafts, publishing, and version restore.' },
    { icon: QrCode, title: 'Dynamic QR & Table Engine', desc: 'Table, restaurant, takeaway, and campaign QR codes with PNG/SVG/PDF export and scan analytics.' },
    { icon: ChefHat, title: 'Kitchen Display System (KDS)', desc: 'Dark-first touch board columns with elapsed timers, priority flags, and validated order transitions.' },
    { icon: Receipt, title: 'Immutable Invoicing & Payments', desc: '58/80mm thermal, A4, and PDF snapshots with pluggable payment adapters and idempotent webhooks.' },
    { icon: Smartphone, title: 'Android Manager & Kitchen Apps', desc: 'Dedicated Flutter apps communicating securely with /api/v1 via encrypted device token storage.' },
    { icon: Monitor, title: '4K Digital Signage', desc: 'Purpose-built 16:9 UHD menu boards and promotional slide rotations.' },
    { icon: BarChart3, title: 'Multi-Tenant Analytics', desc: 'Daily, weekly, and monthly revenue, peak hours, top products, and payment reconciliation.' },
    { icon: Lock, title: 'Enterprise Security Core', desc: 'Mandatory Developer TOTP MFA, tenant query scopes, RBAC permissions, and immutable audit logs.' },
];
</script>

<template>
    <PublicLayout>
        <section class="mx-auto max-w-7xl px-4 py-12 sm:px-6 lg:px-8">
            <h1 class="text-3xl font-bold tracking-tight text-(--ros-text-primary)">{{ t('public.features_title') }}</h1>
            <p class="mt-2 max-w-2xl text-sm text-(--ros-text-secondary)">{{ t('public.features_subtitle') }}</p>

            <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
                <article
                    v-for="mod in modules"
                    :key="mod.title"
                    class="rounded-2xl border border-(--ros-border) bg-white p-6"
                >
                    <span class="inline-flex h-10 w-10 items-center justify-center rounded-xl bg-blue-50 text-(--ros-primary)">
                        <component :is="mod.icon" class="h-5 w-5" :stroke-width="1.8" />
                    </span>
                    <h2 class="mt-4 text-base font-bold text-(--ros-text-primary)">{{ mod.title }}</h2>
                    <p class="mt-2 text-xs leading-relaxed text-(--ros-text-secondary)">{{ mod.desc }}</p>
                </article>
            </div>
        </section>
    </PublicLayout>
</template>
