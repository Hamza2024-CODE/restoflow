<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import { ExternalLink, FolderGit2, Globe, Mail, MapPin, ShieldCheck, Sparkles, UserCheck } from 'lucide-vue-next';

const { t } = useI18n();

const connectLinks = [
    {
        id: 'email',
        label: 'Email',
        value: 'boubakarseddikh@gmail.com',
        href: 'mailto:boubakarseddikh@gmail.com',
        colorClass: 'border-red-200 bg-red-50 text-red-700 hover:bg-red-100',
        icon: Mail,
    },
    {
        id: 'linkedin',
        label: 'LinkedIn',
        value: 'Hamza Boubakar Seddik',
        href: 'https://www.linkedin.com/in/hamza-boubakare-seddike',
        colorClass: 'border-blue-200 bg-blue-50 text-blue-700 hover:bg-blue-100',
        icon: ExternalLink,
    },
    {
        id: 'portfolio',
        label: 'Portfolio',
        value: 'Live Platform',
        href: 'https://github.com/Hamza2024-CODE/hamza-Portfolio',
        colorClass: 'border-teal-200 bg-teal-50 text-teal-800 hover:bg-teal-100',
        icon: FolderGit2,
    },
    {
        id: 'website',
        label: 'Website',
        value: 'hamza-boubakare-seddike.gt.tc',
        href: 'https://hamza-boubakare-seddike.gt.tc/?i=1',
        colorClass: 'border-emerald-200 bg-emerald-50 text-emerald-800 hover:bg-emerald-100',
        icon: Globe,
    },
];
</script>

<template>
    <section class="relative w-full overflow-hidden bg-[#0F172A] px-6 py-16 text-white sm:px-10 lg:px-16">
        <div class="pointer-events-none absolute -top-20 start-1/3 h-80 w-80 rounded-full bg-teal-500/20 blur-3xl" />
        <div class="pointer-events-none absolute -bottom-24 end-1/4 h-80 w-80 rounded-full bg-blue-500/20 blur-3xl" />
        <div class="ros-glass-dark relative z-10 grid w-full gap-10 rounded-3xl p-6 sm:p-10 lg:grid-cols-12 lg:items-center">
            <div class="space-y-5 lg:col-span-7">
                <div class="inline-flex items-center gap-2 rounded-full border border-emerald-400/30 bg-emerald-500/10 px-4 py-1.5 text-xs font-semibold text-emerald-300">
                    <Sparkles class="h-3.5 w-3.5" />
                    <span>{{ t('developer_card.badge') }}</span>
                </div>

                <div class="flex flex-wrap items-center gap-4">
                    <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-2xl border border-teal-400/30 bg-teal-500/15 text-teal-300">
                        <UserCheck class="h-8 w-8" />
                    </div>
                    <div>
                        <h2 class="text-2xl font-bold tracking-tight text-white sm:text-4xl">Hamza Boubakar Seddik</h2>
                        <p class="mt-1 flex flex-wrap items-center gap-4 text-sm text-slate-300">
                            <span class="inline-flex items-center gap-1.5">
                                <ShieldCheck class="h-4 w-4 text-emerald-400" />
                                {{ t('developer_card.role') }}
                            </span>
                            <span class="inline-flex items-center gap-1.5">
                                <MapPin class="h-4 w-4 text-sky-400" />
                                Algeria · 2026
                            </span>
                        </p>
                    </div>
                </div>

                <p class="max-w-2xl text-base leading-relaxed text-slate-300">
                    {{ t('developer_card.bio') }}
                </p>
            </div>

            <div class="space-y-3 lg:col-span-5">
                <p class="text-xs font-semibold tracking-wider text-slate-400 uppercase">{{ t('developer_card.connect_title') }}</p>
                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-1">
                    <a
                        v-for="item in connectLinks"
                        :key="item.id"
                        :href="item.href"
                        :target="item.id === 'email' ? undefined : '_blank'"
                        :rel="item.id === 'email' ? undefined : 'noopener noreferrer'"
                        class="flex items-center justify-between gap-3 rounded-full border px-5 py-3 text-sm font-medium transition"
                        :class="item.colorClass"
                    >
                        <span class="flex min-w-0 items-center gap-2.5">
                            <svg v-if="item.id === 'linkedin'" class="h-4 w-4 shrink-0 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                                <path d="M19 3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h14m-.5 15.5v-5.3a3.26 3.26 0 0 0-3.26-3.26c-.85 0-1.84.52-2.28 1.3v-1.11h-2.79v8.37h2.79v-4.93c0-.77.62-1.4 1.39-1.4a1.4 1.4 0 0 1 1.4 1.4v4.93h2.75M6.88 8.56a1.68 1.68 0 0 0 1.68-1.68c0-.93-.75-1.69-1.68-1.69a1.69 1.69 0 0 0-1.69 1.69c0 .93.76 1.68 1.69 1.68m1.39 9.94v-8.37H5.5v8.37h2.77z" />
                            </svg>
                            <component :is="item.icon" v-else class="h-4 w-4 shrink-0" />
                            <span class="truncate font-semibold">{{ item.label }}</span>
                        </span>
                        <span class="truncate font-mono text-xs opacity-85">{{ item.value }}</span>
                    </a>
                </div>
                <p class="pt-1 text-end font-mono text-[11px] text-slate-400">
                    Built by <strong class="text-slate-200">Hamza Boubakar Seddik</strong> · Algeria · 2026
                </p>
            </div>
        </div>
    </section>
</template>
