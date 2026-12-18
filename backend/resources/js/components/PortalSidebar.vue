<script setup lang="ts">
import { type Component, computed, ref, watch } from 'vue';
import { RouterLink, useRoute } from 'vue-router';
import { useI18n } from 'vue-i18n';
import {
    ChevronDown,
    ChevronLeft,
    ChevronRight,
    FolderGit2,
    Globe,
    Home,
    LogOut,
    Mail,
    MapPin,
    UserCheck,
    X,
} from 'lucide-vue-next';

export interface SidebarChildItem {
    to: string;
    labelKey: string;
    badge?: number | string | null;
}

export interface SidebarNavItem {
    id: string;
    to?: string;
    icon: Component;
    labelKey: string;
    badge?: number | string | null;
    badgeVariant?: 'amber' | 'emerald' | 'blue';
    children?: SidebarChildItem[];
}

const props = defineProps<{
    items: SidebarNavItem[];
    workspaceTitle: string;
    workspaceSubtitle: string;
    userName: string;
    userEmail?: string;
    brandIcon: Component;
    mobileOpen: boolean;
    homeTo?: string;
    storageKey?: string;
}>();

const emit = defineEmits<{
    (e: 'update:mobileOpen', value: boolean): void;
    (e: 'logout'): void;
}>();

const { t } = useI18n();
const route = useRoute();
const persistKey = computed(() => props.storageKey || 'ros_sidebar_collapsed');
const collapsed = ref(typeof localStorage !== 'undefined' && localStorage.getItem(persistKey.value) === 'true');
const openGroups = ref<Record<string, boolean>>({});
const hoveredGroupId = ref<string | null>(null);

function isPathMatch(targetPath: string, currentPath: string): boolean {
    if (targetPath === '/app' || targetPath === '/developer') {
        return currentPath === targetPath;
    }
    return currentPath === targetPath || currentPath.startsWith(`${targetPath}/`);
}

function isItemActive(item: SidebarNavItem): boolean {
    if (item.to && isPathMatch(item.to, route.path)) return true;
    if (item.children?.some((c) => isPathMatch(c.to, route.path))) return true;
    return false;
}

function syncActiveGroups(): void {
    for (const item of props.items) {
        if (item.children?.length && isItemActive(item)) {
            openGroups.value[item.id] = true;
        }
    }
}

watch(() => route.path, syncActiveGroups, { immediate: true });

function toggleCollapse(): void {
    collapsed.value = !collapsed.value;
    hoveredGroupId.value = null;
    if (typeof localStorage !== 'undefined') {
        localStorage.setItem(persistKey.value, collapsed.value ? 'true' : 'false');
    }
}

function toggleGroup(id: string): void {
    if (collapsed.value) {
        hoveredGroupId.value = hoveredGroupId.value === id ? null : id;
        return;
    }
    openGroups.value[id] = !openGroups.value[id];
}

function badgeClass(variant?: 'amber' | 'emerald' | 'blue'): string {
    if (variant === 'emerald') return 'bg-emerald-500 text-slate-950';
    if (variant === 'blue') return 'bg-(--ros-primary) text-white';
    return 'bg-amber-400 text-slate-950';
}
</script>

<template>
    <!-- Desktop Architectural Floating Dark Sidebar -->
    <div class="hidden shrink-0 lg:block lg:p-3">
        <aside
            data-portal-sidebar
            :data-collapsed="collapsed ? 'true' : 'false'"
            class="relative sticky top-3 flex h-[calc(100dvh-1.5rem)] flex-col rounded-[1.75rem] border border-white/10 bg-[#141720] text-slate-100 shadow-2xl shadow-slate-950/35 transition-[width] duration-200 ease-out"
            :class="collapsed ? 'w-[80px]' : 'w-[276px]'"
        >
            <!-- Circular Edge Collapse Button -->
            <button
                type="button"
                data-sidebar-collapse-btn
                :aria-label="collapsed ? t('sidebar.expand') : t('sidebar.collapse')"
                :title="collapsed ? t('sidebar.expand') : t('sidebar.collapse')"
                class="absolute top-10 -end-3.5 z-40 flex h-7 w-7 items-center justify-center rounded-full bg-(--ros-primary) text-white shadow-lg shadow-blue-600/40 ring-2 ring-[#0E1118] transition hover:scale-105 hover:bg-blue-400"
                @click="toggleCollapse"
            >
                <ChevronRight v-if="collapsed" class="h-4 w-4 rtl:rotate-180" />
                <ChevronLeft v-else class="h-4 w-4 rtl:rotate-180" />
            </button>

            <!-- Top Window Dots + Profile Identity Header -->
            <div class="border-b border-white/[0.07] px-4 pt-4 pb-4">
                <div class="mb-4 flex items-center gap-1.5" :class="collapsed ? 'justify-center' : ''">
                    <span class="h-2.5 w-2.5 rounded-full bg-[#FF5F56]" />
                    <span class="h-2.5 w-2.5 rounded-full bg-[#FFBD2E]" />
                    <span class="h-2.5 w-2.5 rounded-full bg-[#27C93F]" />
                </div>

                <div class="flex items-center gap-3" :class="collapsed ? 'justify-center' : ''">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-gradient-to-br from-teal-500 to-blue-600 text-white shadow-md shadow-blue-950/50">
                        <component :is="brandIcon" class="h-5 w-5" />
                    </span>
                    <div v-if="!collapsed" class="min-w-0 flex-1">
                        <p class="truncate text-[11px] font-medium text-slate-400">{{ workspaceSubtitle }}</p>
                        <p class="truncate text-sm font-extrabold tracking-tight text-white">{{ workspaceTitle }}</p>
                    </div>
                </div>
            </div>

            <!-- Scrollable Tree Navigation -->
            <nav class="flex-1 space-y-1.5 overflow-y-auto px-3 py-4" :aria-label="t('sidebar.navigation_label')">
                <div
                    v-for="item in items"
                    :key="item.id"
                    class="relative"
                    @mouseenter="collapsed && item.children?.length ? (hoveredGroupId = item.id) : undefined"
                    @mouseleave="collapsed ? (hoveredGroupId = null) : undefined"
                >
                    <!-- Active Green Start-Edge Indicator Pill -->
                    <span
                        v-if="isItemActive(item)"
                        aria-hidden="true"
                        class="absolute start-0 top-2.5 z-10 h-6 w-1 rounded-e-full bg-emerald-400 shadow-[0_0_10px_#10B981]"
                    />

                    <!-- Flat Route Link -->
                    <RouterLink
                        v-if="!item.children?.length && item.to"
                        :to="item.to"
                        class="group flex items-center gap-3 rounded-2xl px-3 py-2.5 text-sm font-medium transition-colors"
                        :class="[
                            isItemActive(item)
                                ? 'bg-white/[0.08] text-white'
                                : 'text-slate-300 hover:bg-white/[0.05] hover:text-white',
                            collapsed ? 'justify-center px-2' : '',
                        ]"
                        :title="collapsed ? t(item.labelKey) : undefined"
                    >
                        <component :is="item.icon" class="h-4.5 w-4.5 shrink-0" :stroke-width="1.85" />
                        <span v-if="!collapsed" class="min-w-0 flex-1 truncate">{{ t(item.labelKey) }}</span>
                        <span
                            v-if="!collapsed && item.badge !== undefined && item.badge !== null && Number(item.badge) > 0"
                            class="rounded-md px-1.5 py-0.5 text-[11px] font-bold tabular-nums"
                            :class="badgeClass(item.badgeVariant)"
                        >
                            {{ item.badge }}
                        </span>
                        <span
                            v-if="collapsed && item.badge !== undefined && item.badge !== null && Number(item.badge) > 0"
                            class="absolute top-1.5 end-2 flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-[9px] font-extrabold tabular-nums"
                            :class="badgeClass(item.badgeVariant)"
                        >
                            {{ item.badge }}
                        </span>
                    </RouterLink>

                    <!-- Accordion Group with Tree Submenu -->
                    <template v-else>
                        <button
                            type="button"
                            class="group flex w-full items-center gap-3 rounded-2xl px-3 py-2.5 text-sm font-medium transition-colors"
                            :class="[
                                isItemActive(item) || openGroups[item.id]
                                    ? 'bg-white/[0.07] text-white'
                                    : 'text-slate-300 hover:bg-white/[0.05] hover:text-white',
                                collapsed ? 'justify-center px-2' : '',
                            ]"
                            :aria-expanded="!collapsed ? Boolean(openGroups[item.id]) : hoveredGroupId === item.id"
                            @click="toggleGroup(item.id)"
                        >
                            <component :is="item.icon" class="h-4.5 w-4.5 shrink-0" :stroke-width="1.85" />
                            <span v-if="!collapsed" class="min-w-0 flex-1 truncate text-start">{{ t(item.labelKey) }}</span>
                            <span
                                v-if="!collapsed && item.badge !== undefined && item.badge !== null && Number(item.badge) > 0"
                                class="rounded-md px-1.5 py-0.5 text-[11px] font-bold tabular-nums"
                                :class="badgeClass(item.badgeVariant)"
                            >
                                {{ item.badge }}
                            </span>
                            <ChevronDown
                                v-if="!collapsed"
                                class="h-4 w-4 shrink-0 text-slate-400 transition-transform duration-200"
                                :class="openGroups[item.id] ? 'rotate-180 text-white' : ''"
                            />
                            <span
                                v-if="collapsed && item.badge !== undefined && item.badge !== null && Number(item.badge) > 0"
                                class="absolute top-1.5 end-2 flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-[9px] font-extrabold tabular-nums"
                                :class="badgeClass(item.badgeVariant)"
                            >
                                {{ item.badge }}
                            </span>
                        </button>

                        <!-- Expanded Tree Children with Connectors -->
                        <div
                            v-if="!collapsed && openGroups[item.id] && item.children?.length"
                            class="relative mt-1.5 ms-5 space-y-1 border-s border-slate-700/80 ps-3.5"
                        >
                            <RouterLink
                                v-for="child in item.children"
                                :key="child.to"
                                :to="child.to"
                                class="relative flex items-center justify-between gap-2 rounded-xl px-3 py-2 text-xs font-medium transition-colors"
                                :class="
                                    isPathMatch(child.to, route.path)
                                        ? 'bg-white/[0.1] font-semibold text-white'
                                        : 'text-slate-400 hover:bg-white/[0.04] hover:text-slate-100'
                                "
                            >
                                <span
                                    aria-hidden="true"
                                    class="pointer-events-none absolute -start-3.5 top-1/2 h-px w-3 -translate-y-1/2 bg-slate-700/80"
                                />
                                <span class="truncate">{{ t(child.labelKey) }}</span>
                                <span class="flex shrink-0 items-center gap-1.5">
                                    <span
                                        v-if="child.badge !== undefined && child.badge !== null && Number(child.badge) > 0"
                                        class="rounded px-1.5 py-0.5 text-[10px] font-bold tabular-nums bg-white/10 text-teal-300"
                                    >
                                        {{ child.badge }}
                                    </span>
                                    <ChevronRight v-if="isPathMatch(child.to, route.path)" class="h-3.5 w-3.5 text-emerald-400 rtl:rotate-180" />
                                </span>
                            </RouterLink>
                        </div>

                        <!-- Collapsed Icon-Rail Floating Popover Tree -->
                        <div
                            v-if="collapsed && hoveredGroupId === item.id && item.children?.length"
                            class="absolute start-full top-0 z-50 ms-3 w-60 rounded-2xl border border-white/15 bg-[#181C28]/95 p-3 shadow-2xl backdrop-blur-xl"
                        >
                            <div class="mb-2 border-b border-white/10 pb-2 text-xs font-bold text-white">
                                {{ t(item.labelKey) }}
                            </div>
                            <div class="ms-2 space-y-1 border-s border-slate-700/80 ps-3">
                                <RouterLink
                                    v-for="child in item.children"
                                    :key="child.to"
                                    :to="child.to"
                                    class="relative flex items-center justify-between gap-2 rounded-xl px-3 py-2 text-xs font-medium transition-colors"
                                    :class="
                                        isPathMatch(child.to, route.path)
                                            ? 'bg-white/[0.1] font-semibold text-white'
                                            : 'text-slate-300 hover:bg-white/[0.05] hover:text-white'
                                    "
                                    @click="hoveredGroupId = null"
                                >
                                    <span
                                        aria-hidden="true"
                                        class="pointer-events-none absolute -start-3 top-1/2 h-px w-2.5 -translate-y-1/2 bg-slate-700/80"
                                    />
                                    <span class="truncate">{{ t(child.labelKey) }}</span>
                                    <ChevronRight v-if="isPathMatch(child.to, route.path)" class="h-3.5 w-3.5 text-emerald-400 rtl:rotate-180" />
                                </RouterLink>
                            </div>
                        </div>
                    </template>
                </div>
            </nav>

            <!-- Permanent Developer Identity Card + User Controls -->
            <div class="space-y-3 border-t border-white/[0.07] p-3">
                <!-- Always-visible Developer Card (Dashed Architectural Box inspired by Reference) -->
                <div
                    data-sidebar-developer-card
                    class="rounded-2xl border border-dashed border-slate-700/80 bg-white/[0.025] p-3 transition hover:border-teal-400/45"
                    :class="collapsed ? 'flex flex-col items-center p-2' : ''"
                >
                    <RouterLink
                        to="/creator"
                        class="flex items-center gap-3"
                        :class="collapsed ? 'justify-center' : ''"
                        :title="collapsed ? 'Hamza Boubakar Seddik' : undefined"
                    >
                        <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-(--ros-primary) text-white shadow-lg shadow-blue-600/35">
                            <UserCheck class="h-4.5 w-4.5" />
                        </span>
                        <div v-if="!collapsed" class="min-w-0 flex-1">
                            <p class="truncate text-[10px] font-semibold text-teal-300">{{ t('sidebar.developer_label') }}</p>
                            <p class="truncate text-xs font-extrabold text-white">Hamza Boubakar Seddik</p>
                            <p class="mt-0.5 flex items-center gap-1 text-[10px] text-slate-400">
                                <MapPin class="h-3 w-3 text-sky-400" />
                                <span>Algeria · 2026</span>
                            </p>
                        </div>
                    </RouterLink>

                    <div v-if="!collapsed" class="mt-2.5 flex items-center justify-between gap-1.5 border-t border-white/[0.07] pt-2.5">
                        <a
                            href="mailto:boubakarseddikh@gmail.com"
                            aria-label="Email Developer"
                            class="flex h-7 flex-1 items-center justify-center rounded-lg bg-white/[0.05] text-slate-300 transition hover:bg-rose-500/20 hover:text-white"
                        >
                            <Mail class="h-3.5 w-3.5" />
                        </a>
                        <a
                            href="https://github.com/Hamza2024-CODE/hamza-Portfolio"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="Developer Portfolio"
                            class="flex h-7 flex-1 items-center justify-center rounded-lg bg-white/[0.05] text-slate-300 transition hover:bg-teal-500/20 hover:text-white"
                        >
                            <FolderGit2 class="h-3.5 w-3.5" />
                        </a>
                        <a
                            href="https://hamza-boubakare-seddike.gt.tc/?i=1"
                            target="_blank"
                            rel="noopener noreferrer"
                            aria-label="Developer Website"
                            class="flex h-7 flex-1 items-center justify-center rounded-lg bg-white/[0.05] text-slate-300 transition hover:bg-emerald-500/20 hover:text-white"
                        >
                            <Globe class="h-3.5 w-3.5" />
                        </a>
                    </div>
                </div>

                <!-- Authenticated Account & Actions -->
                <div v-if="!collapsed" class="flex items-center justify-between gap-2 rounded-2xl bg-white/[0.04] px-3 py-2">
                    <div class="min-w-0">
                        <p class="truncate text-xs font-bold text-white">{{ userName }}</p>
                        <p v-if="userEmail" class="truncate text-[10px] text-slate-400">{{ userEmail }}</p>
                    </div>
                    <div class="flex shrink-0 items-center gap-1">
                        <RouterLink
                            v-if="homeTo"
                            :to="homeTo"
                            :title="t('nav.home')"
                            class="flex h-8 w-8 items-center justify-center rounded-xl text-slate-300 transition hover:bg-white/10 hover:text-white"
                        >
                            <Home class="h-4 w-4" />
                        </RouterLink>
                        <button
                            type="button"
                            :title="t('nav.logout')"
                            :aria-label="t('nav.logout')"
                            class="flex h-8 w-8 items-center justify-center rounded-xl text-red-300 transition hover:bg-red-500/20 hover:text-red-200"
                            @click="emit('logout')"
                        >
                            <LogOut class="h-4 w-4" />
                        </button>
                    </div>
                </div>
                <button
                    v-else
                    type="button"
                    :title="t('nav.logout')"
                    :aria-label="t('nav.logout')"
                    class="flex h-10 w-full items-center justify-center rounded-2xl bg-red-500/15 text-red-300 transition hover:bg-red-500/25"
                    @click="emit('logout')"
                >
                    <LogOut class="h-4 w-4" />
                </button>
            </div>
        </aside>
    </div>

    <!-- Mobile Slide-Out Architectural Sidebar -->
    <div v-if="mobileOpen" class="fixed inset-0 z-50 flex lg:hidden">
        <div class="flex h-full w-76 max-w-[85vw] flex-col bg-[#141720] p-4 text-slate-100 shadow-2xl">
            <div class="flex items-center justify-between border-b border-white/10 pb-4">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-gradient-to-br from-teal-500 to-blue-600 text-white">
                        <component :is="brandIcon" class="h-4.5 w-4.5" />
                    </span>
                    <div class="min-w-0">
                        <p class="truncate text-xs font-bold text-white">{{ workspaceTitle }}</p>
                        <p class="truncate text-[10px] text-slate-400">{{ workspaceSubtitle }}</p>
                    </div>
                </div>
                <button
                    type="button"
                    class="rounded-full p-1.5 text-slate-400 hover:bg-white/10 hover:text-white"
                    @click="emit('update:mobileOpen', false)"
                >
                    <X class="h-5 w-5" />
                </button>
            </div>

            <nav class="mt-4 flex-1 space-y-1.5 overflow-y-auto">
                <div v-for="item in items" :key="item.id">
                    <RouterLink
                        v-if="!item.children?.length && item.to"
                        :to="item.to"
                        class="flex items-center justify-between gap-3 rounded-xl px-3.5 py-2.5 text-sm font-medium"
                        :class="isItemActive(item) ? 'bg-white/10 text-white' : 'text-slate-300'"
                        @click="emit('update:mobileOpen', false)"
                    >
                        <span class="flex items-center gap-3 min-w-0">
                            <component :is="item.icon" class="h-4 w-4 shrink-0" />
                            <span class="truncate">{{ t(item.labelKey) }}</span>
                        </span>
                    </RouterLink>
                    <template v-else>
                        <button
                            type="button"
                            class="flex w-full items-center justify-between gap-3 rounded-xl px-3.5 py-2.5 text-sm font-medium"
                            :class="isItemActive(item) ? 'bg-white/10 text-white' : 'text-slate-300'"
                            @click="openGroups[item.id] = !openGroups[item.id]"
                        >
                            <span class="flex items-center gap-3 min-w-0">
                                <component :is="item.icon" class="h-4 w-4 shrink-0" />
                                <span class="truncate">{{ t(item.labelKey) }}</span>
                            </span>
                            <ChevronDown class="h-4 w-4 shrink-0" :class="openGroups[item.id] ? 'rotate-180' : ''" />
                        </button>
                        <div v-if="openGroups[item.id] && item.children?.length" class="ms-4 mt-1 space-y-1 border-s border-slate-700 ps-3">
                            <RouterLink
                                v-for="child in item.children"
                                :key="child.to"
                                :to="child.to"
                                class="block rounded-lg px-3 py-2 text-xs font-medium"
                                :class="isPathMatch(child.to, route.path) ? 'bg-white/10 text-white' : 'text-slate-400'"
                                @click="emit('update:mobileOpen', false)"
                            >
                                {{ t(child.labelKey) }}
                            </RouterLink>
                        </div>
                    </template>
                </div>
            </nav>

            <!-- Developer Info in Mobile Drawer -->
            <div class="mt-3 space-y-2 border-t border-white/10 pt-3">
                <RouterLink
                    to="/creator"
                    class="flex items-center gap-2.5 rounded-xl border border-dashed border-slate-700 bg-white/[0.03] p-2.5 text-xs"
                    @click="emit('update:mobileOpen', false)"
                >
                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-(--ros-primary) text-white">
                        <UserCheck class="h-4 w-4" />
                    </span>
                    <span class="min-w-0">
                        <span class="block text-[10px] font-semibold text-teal-300">{{ t('sidebar.developer_label') }}</span>
                        <span class="block truncate font-bold text-white">Hamza Boubakar Seddik</span>
                    </span>
                </RouterLink>
                <button
                    type="button"
                    class="inline-flex w-full items-center justify-center gap-2 rounded-xl bg-red-500/20 px-3 py-2 text-xs font-semibold text-red-200"
                    @click="emit('logout')"
                >
                    <LogOut class="h-3.5 w-3.5" />
                    <span>{{ t('nav.logout') }}</span>
                </button>
            </div>
        </div>
        <div class="flex-1 bg-slate-950/65 backdrop-blur-xs" @click="emit('update:mobileOpen', false)" />
    </div>
</template>
