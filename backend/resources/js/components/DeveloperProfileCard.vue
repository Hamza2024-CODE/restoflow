<script setup lang="ts">
import { useI18n } from 'vue-i18n';
import {
    ArrowUpRight,
    CheckCircle2,
    FolderGit2,
    Globe,
    Mail,
    MapPin,
    ShieldCheck,
    Sparkles,
    UserCheck,
} from 'lucide-vue-next';

const { t, tm } = useI18n();

const connectLinks = [
    {
        id: 'email',
        label: 'Email',
        value: 'boubakarseddikh@gmail.com',
        href: 'mailto:boubakarseddikh@gmail.com',
        badgeClass: 'border-rose-400/30 bg-rose-500/15 text-rose-300',
        ringHover: 'hover:border-rose-400/45',
        icon: Mail,
    },
    {
        id: 'linkedin',
        label: 'LinkedIn',
        value: 'Hamza Boubakar Seddik',
        href: 'https://www.linkedin.com/in/hamza-boubakare-seddike',
        badgeClass: 'border-sky-400/30 bg-sky-500/15 text-sky-300',
        ringHover: 'hover:border-sky-400/45',
        icon: ArrowUpRight,
    },
    {
        id: 'portfolio',
        label: 'Portfolio',
        value: 'Live Platform',
        href: 'https://github.com/Hamza2024-CODE/hamza-Portfolio',
        badgeClass: 'border-teal-400/30 bg-teal-500/15 text-teal-300',
        ringHover: 'hover:border-teal-400/45',
        icon: FolderGit2,
    },
    {
        id: 'website',
        label: 'Website',
        value: 'hamza-boubakare-seddike.gt.tc',
        href: 'https://hamza-boubakare-seddike.gt.tc/?i=1',
        badgeClass: 'border-emerald-400/30 bg-emerald-500/15 text-emerald-300',
        ringHover: 'hover:border-emerald-400/45',
        icon: Globe,
    },
];
</script>

<template>
    <section
        data-developer-showcase
        class="relative w-full overflow-hidden bg-[#070B16] px-6 py-20 text-white sm:px-10 lg:px-16"
    >
        <!-- Ambient Radial Light & Architectural Grid -->
        <div
            class="pointer-events-none absolute inset-0 bg-[linear-gradient(to_right,rgba(255,255,255,0.03)_1px,transparent_1px),linear-gradient(to_bottom,rgba(255,255,255,0.03)_1px,transparent_1px)] bg-[size:44px_44px]"
        />
        <div class="pointer-events-none absolute -top-28 start-1/4 h-96 w-96 rounded-full bg-teal-500/20 blur-3xl" />
        <div class="pointer-events-none absolute -bottom-28 end-1/4 h-96 w-96 rounded-full bg-blue-600/20 blur-3xl" />

        <div class="relative z-10 mx-auto w-full rounded-[2rem] bg-gradient-to-br from-teal-500/25 via-white/10 to-blue-500/25 p-[1px] shadow-2xl shadow-slate-950/70">
            <div class="ros-glass-dark grid w-full gap-10 rounded-[calc(2rem-1px)] bg-[#0B1222]/90 p-6 sm:p-10 lg:grid-cols-12 lg:items-stretch lg:p-12">
                <!-- Left Editorial Profile Column -->
                <div class="flex flex-col justify-between space-y-7 lg:col-span-7">
                    <div class="space-y-6">
                        <div class="flex flex-wrap items-center gap-3">
                            <span class="inline-flex items-center gap-2 rounded-full border border-emerald-400/30 bg-emerald-500/10 px-4 py-1.5 text-xs font-semibold text-emerald-300 backdrop-blur-md">
                                <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse" />
                                <Sparkles class="h-3.5 w-3.5" />
                                <span>{{ t('developer_card.badge') }}</span>
                            </span>
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-white/10 bg-white/[0.04] px-3.5 py-1.5 text-xs font-medium text-slate-300">
                                <MapPin class="h-3.5 w-3.5 text-sky-400" />
                                <span>Algeria · 2026</span>
                            </span>
                        </div>

                        <div class="flex flex-wrap items-center gap-5">
                            <div class="rounded-2xl bg-gradient-to-br from-teal-400 via-emerald-400 to-blue-500 p-[1.5px] shadow-lg shadow-teal-500/20">
                                <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-[calc(1rem-1.5px)] bg-[#0B1222] text-teal-300 sm:h-20 sm:w-20">
                                    <UserCheck class="h-8 w-8 sm:h-9 sm:w-9" :stroke-width="1.8" />
                                </div>
                            </div>
                            <div class="min-w-0">
                                <h2 class="text-2xl font-extrabold tracking-tight text-white sm:text-4xl">
                                    Hamza Boubakar Seddik
                                </h2>
                                <p class="mt-2 inline-flex items-center gap-2 text-sm font-medium text-teal-200/90">
                                    <ShieldCheck class="h-4 w-4 shrink-0 text-emerald-400" />
                                    <span>{{ t('developer_card.role') }}</span>
                                </p>
                            </div>
                        </div>

                        <p class="max-w-2xl text-base leading-relaxed text-slate-300">
                            {{ t('developer_card.bio') }}
                        </p>
                    </div>

                    <!-- Product Highlights Strip -->
                    <div class="grid gap-3 pt-2 sm:grid-cols-3">
                        <div
                            v-for="(item, idx) in (tm('developer_card.highlights') as Array<{ value: string; label: string }>)"
                            :key="idx"
                            class="rounded-2xl border border-white/10 bg-white/[0.04] p-4 backdrop-blur-md transition hover:border-teal-400/35 hover:bg-white/[0.07]"
                        >
                            <div class="flex items-center justify-between gap-2">
                                <span class="font-mono text-lg font-extrabold text-teal-300">{{ item.value }}</span>
                                <CheckCircle2 class="h-4 w-4 text-emerald-400/80" />
                            </div>
                            <p class="mt-1 text-xs font-medium text-slate-300">{{ item.label }}</p>
                        </div>
                    </div>
                </div>

                <!-- Right Frosted Connect Dock -->
                <div class="flex flex-col justify-between rounded-3xl border border-white/10 bg-white/[0.03] p-5 backdrop-blur-xl sm:p-7 lg:col-span-5">
                    <div>
                        <div class="flex items-center justify-between gap-3 border-b border-white/10 pb-4">
                            <div>
                                <h3 class="text-base font-bold text-white">{{ t('developer_card.connect_title') }}</h3>
                                <p class="mt-1 text-xs text-slate-400">{{ t('developer_card.connect_subtitle') }}</p>
                            </div>
                        </div>

                        <div class="mt-5 grid gap-3 sm:grid-cols-2 lg:grid-cols-1">
                            <a
                                v-for="item in connectLinks"
                                :key="item.id"
                                :href="item.href"
                                :target="item.id === 'email' ? undefined : '_blank'"
                                :rel="item.id === 'email' ? undefined : 'noopener noreferrer'"
                                class="group flex items-center justify-between gap-3 rounded-2xl border border-white/10 bg-white/[0.04] px-4 py-3 text-sm transition duration-200 hover:-translate-y-0.5 hover:bg-white/[0.09]"
                                :class="item.ringHover"
                            >
                                <span class="flex min-w-0 items-center gap-3">
                                    <span
                                        class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl border transition group-hover:scale-105"
                                        :class="item.badgeClass"
                                    >
                                        <svg v-if="item.id === 'linkedin'" class="h-4 w-4 shrink-0 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                                            <path d="M19 3a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h14m-.5 15.5v-5.3a3.26 3.26 0 0 0-3.26-3.26c-.85 0-1.84.52-2.28 1.3v-1.11h-2.79v8.37h2.79v-4.93c0-.77.62-1.4 1.39-1.4a1.4 1.4 0 0 1 1.4 1.4v4.93h2.75M6.88 8.56a1.68 1.68 0 0 0 1.68-1.68c0-.93-.75-1.69-1.68-1.69a1.69 1.69 0 0 0-1.69 1.69c0 .93.76 1.68 1.69 1.68m1.39 9.94v-8.37H5.5v8.37h2.77z" />
                                        </svg>
                                        <component :is="item.icon" v-else class="h-4 w-4 shrink-0" />
                                    </span>
                                    <span class="min-w-0">
                                        <span class="block text-xs font-bold text-white">{{ item.label }}</span>
                                        <span dir="ltr" class="block truncate font-mono text-[11px] text-slate-400 group-hover:text-slate-200">{{ item.value }}</span>
                                    </span>
                                </span>
                                <ArrowUpRight class="h-4 w-4 shrink-0 text-slate-500 transition group-hover:text-white rtl:-scale-x-100" />
                            </a>
                        </div>
                    </div>

                    <div class="mt-6 flex flex-wrap items-center justify-between gap-2 border-t border-white/10 pt-4 text-[11px] text-slate-400">
                        <span class="font-mono">Built by <strong class="text-slate-200">Hamza Boubakar Seddik</strong></span>
                        <span class="font-mono text-teal-300/90">Algeria · 2026</span>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
