<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import {
    AlertTriangle,
    BellRing,
    CheckCircle2,
    Filter,
    Layers,
    MonitorPlay,
    Plus,
    Search,
    Trash2,
    WifiOff,
    X,
} from 'lucide-vue-next';
import { api } from '@/services/api';
import SkeletonLoader from '@/components/SkeletonLoader.vue';
import type {
    KdsColumnKey,
    KdsPriorityLevel,
    KitchenBoardPayload,
    KitchenMetricsPayload,
    KitchenOrderTicket,
    KitchenStationManageRecord,
} from '@/services/kitchenService';
import {
    kitchenService,
} from '@/services/kitchenService';
import { useAuthStore } from '@/stores/auth';
import { useKitchenPolling } from '@/composables/useKitchenPolling';
import { useKitchenSound, type KitchenAlertKind } from '@/composables/useKitchenSound';
import KitchenHeader from '@/components/kitchen/KitchenHeader.vue';
import KitchenStatistics from '@/components/kitchen/KitchenStatistics.vue';
import KitchenStationSelector from '@/components/kitchen/KitchenStationSelector.vue';
import KitchenBoard from '@/components/kitchen/KitchenBoard.vue';
import type { LocaleCode, LocalizedText } from '@/types';

const DARK_KEY = 'ros_kds_dark_mode';
const DENSITY_KEY = 'ros_kds_density';
const AUTOSCROLL_KEY = 'ros_kds_autoscroll';

const { t, locale } = useI18n();
const auth = useAuthStore();
const sound = useKitchenSound();

const darkMode = ref(localStorage.getItem(DARK_KEY) !== 'false');
const density = ref<'comfortable' | 'compact'>(
    localStorage.getItem(DENSITY_KEY) === 'compact' ? 'compact' : 'comfortable'
);
const autoScroll = ref(localStorage.getItem(AUTOSCROLL_KEY) === 'true');
const isFullscreen = ref(false);
const fullscreenSupported = ref(
    typeof document !== 'undefined' &&
        Boolean((document as any).fullscreenEnabled && document.documentElement?.requestFullscreen)
);
const fullscreenBanner = ref('');

const selectedStationUuid = ref('');
const filterOrderType = ref<'' | 'dine_in' | 'takeaway' | 'pickup'>('');
const filterPriority = ref<'' | KdsPriorityLevel>('');
const ticketSearch = ref('');
const focusedColumn = ref<KdsColumnKey | null>(null);

const board = ref<KitchenBoardPayload | null>(null);
const metrics = ref<KitchenMetricsPayload | null>(null);
const initialLoading = ref(true);
const errorMessage = ref('');
const alertBanner = ref<{ kind: KitchenAlertKind; message: string; orderNumber?: string } | null>(null);
const serverOffsetMs = ref(0);
const busyOrderUuid = ref<string | null>(null);
const busyItemId = ref<number | null>(null);

// Cancel modal state
const cancelTargetUuid = ref<string | null>(null);
const cancelReason = ref('');

// Station Management modal state
const showStationsModal = ref(false);
const manageStations = ref<KitchenStationManageRecord[]>([]);
const catalogCategories = ref<Array<{ id: number; name: LocalizedText; kitchen_station_id: number | null }>>([]);
const catalogProducts = ref<Array<{ id: number; name: LocalizedText; kitchen_station_id: number | null }>>([]);
const editingStationUuid = ref<string | null>(null);
const selectedAssignCategoryIds = ref<number[]>([]);
const selectedAssignProductIds = ref<number[]>([]);
const stationSaving = ref(false);
const newStationForm = ref({
    code: '',
    name_en: '',
    name_fr: '',
    name_ar: '',
    color: '#3B82F6',
});

let wakeLockSentinel: { release?: () => Promise<void> } | null = null;
let initializedBoard = false;
let previousTicketSnapshot = new Map<string, { isDelayed: boolean; priority: KdsPriorityLevel; status: string }>();

function hasPerm(perm: string): boolean {
    return auth.tenantPermissions.includes(perm);
}

const canOperateOrders = computed(() => hasPerm('kitchen.orders.update') || hasPerm('kitchen.manage'));
const canOperateItems = computed(() => hasPerm('kitchen.items.update') || hasPerm('kitchen.manage'));
const canReopenItems = computed(() => hasPerm('kitchen.manage'));
const canOverrideReady = computed(() => hasPerm('kitchen.manage'));
const canCancelOrders = computed(() => hasPerm('kitchen.manage'));
const canManageStations = computed(() => hasPerm('kitchen.stations.manage') || hasPerm('kitchen.manage'));
const canViewMetrics = computed(() => hasPerm('kitchen.metrics.view') || hasPerm('kitchen.manage') || hasPerm('kitchen.orders.view'));
const canReturnToManager = computed(() => hasPerm('restaurant.dashboard.view'));
const canOpenPos = computed(() => hasPerm('pos.view') || hasPerm('pos.sell'));

const filteredColumns = computed(() => {
    const raw = board.value?.columns;
    if (!raw) return null;
    const q = ticketSearch.value.trim().toLowerCase();
    if (!q) return raw;
    const matchTicket = (tk: KitchenOrderTicket): boolean => {
        if ((tk.order_number || '').toLowerCase().includes(q)) return true;
        if ((tk.table_label || '').toLowerCase().includes(q)) return true;
        if ((tk.customer_name || '').toLowerCase().includes(q)) return true;
        return tk.items.some((it) =>
            [it.product_name?.en, it.product_name?.fr, it.product_name?.ar].filter(Boolean).join(' ').toLowerCase().includes(q)
        );
    };
    return {
        new: (raw.new || []).filter(matchTicket),
        confirmed: (raw.confirmed || []).filter(matchTicket),
        preparing: (raw.preparing || []).filter(matchTicket),
        ready: (raw.ready || []).filter(matchTicket),
    };
});

const restaurantName = computed(() => {
    const rest = auth.activeRestaurant;
    if (!rest) return 'RestoFlow';
    const rawName: unknown = rest.name;
    if (typeof rawName === 'string') return rawName;
    if (rawName && typeof rawName === 'object') {
        const map = rawName as LocalizedText;
        const loc = locale.value as LocaleCode;
        return map[loc] || map.en || map.fr || map.ar || rest.slug;
    }
    return rest.slug;
});

function flattenTickets(data: KitchenBoardPayload): KitchenOrderTicket[] {
    return [
        ...(data.columns.new || []),
        ...(data.columns.confirmed || []),
        ...(data.columns.preparing || []),
        ...(data.columns.ready || []),
    ];
}

function processRealtimeNotifications(data: KitchenBoardPayload): void {
    const tickets = flattenTickets(data);
    const nextSnapshot = new Map<string, { isDelayed: boolean; priority: KdsPriorityLevel; status: string }>();

    for (const tk of tickets) {
        nextSnapshot.set(tk.uuid, {
            isDelayed: tk.is_delayed,
            priority: tk.priority,
            status: tk.status,
        });

        if (!initializedBoard) continue;

        const prev = previousTicketSnapshot.get(tk.uuid);
        if (!prev) {
            const alertKind: KitchenAlertKind = tk.priority === 'urgent' ? 'urgent_order' : 'new_order';
            sound.notifyEvent(`new:${tk.uuid}`, alertKind);
            alertBanner.value = {
                kind: alertKind,
                message: tk.priority === 'urgent' ? t('kds.alert_urgent_order') : t('kds.alert_new_order'),
                orderNumber: tk.order_number,
            };
        } else {
            if (tk.priority === 'urgent' && prev.priority !== 'urgent') {
                sound.notifyEvent(`urgent:${tk.uuid}`, 'urgent_order');
                alertBanner.value = {
                    kind: 'urgent_order',
                    message: t('kds.alert_urgent_order'),
                    orderNumber: tk.order_number,
                };
            }
            if (tk.is_delayed && !prev.isDelayed) {
                sound.notifyEvent(`delayed:${tk.uuid}`, 'delayed_order');
                alertBanner.value = {
                    kind: 'delayed_order',
                    message: t('kds.alert_delayed_order'),
                    orderNumber: tk.order_number,
                };
            }
        }
    }

    previousTicketSnapshot = nextSnapshot;
    initializedBoard = true;
}

async function fetchBoard(): Promise<void> {
    const data = await kitchenService.getBoard({
        station_uuid: selectedStationUuid.value || undefined,
        order_type: filterOrderType.value || undefined,
        priority: filterPriority.value || undefined,
    });

    board.value = data;
    initialLoading.value = false;
    errorMessage.value = '';

    const parsedServer = Date.parse(data.server_now);
    if (!Number.isNaN(parsedServer)) {
        serverOffsetMs.value = parsedServer - Date.now();
    }

    if (data.transport?.poll_interval_seconds) {
        polling.updateIntervalMs(data.transport.poll_interval_seconds * 1000);
    }

    processRealtimeNotifications(data);

    if (canViewMetrics.value) {
        try {
            metrics.value = await kitchenService.getMetrics();
        } catch {
            // Non-blocking metrics refresh failure should never break live ticket display
        }
    }
}

const polling = useKitchenPolling(fetchBoard, {
    baseIntervalMs: 5000,
    maxBackoffMs: 30000,
    inactiveIntervalMs: 20000,
});

watch([selectedStationUuid, filterOrderType, filterPriority], () => {
    void polling.runOnce();
});

function toggleTheme(): void {
    darkMode.value = !darkMode.value;
    localStorage.setItem(DARK_KEY, darkMode.value ? 'true' : 'false');
}

function toggleDensity(): void {
    density.value = density.value === 'comfortable' ? 'compact' : 'comfortable';
    localStorage.setItem(DENSITY_KEY, density.value);
}

function toggleAutoScroll(): void {
    autoScroll.value = !autoScroll.value;
    localStorage.setItem(AUTOSCROLL_KEY, autoScroll.value ? 'true' : 'false');
}

async function toggleFullscreen(): Promise<void> {
    fullscreenBanner.value = '';
    if (!fullscreenSupported.value) {
        fullscreenBanner.value = t('kds.fullscreen_unsupported');
        return;
    }
    try {
        if (!document.fullscreenElement) {
            await document.documentElement.requestFullscreen();
        } else {
            await document.exitFullscreen();
        }
    } catch {
        fullscreenBanner.value = t('kds.fullscreen_unsupported');
    }
}

function syncFullscreenState(): void {
    if (typeof document === 'undefined') return;
    isFullscreen.value = Boolean(document.fullscreenElement);
}

async function acquireWakeLock(): Promise<void> {
    try {
        const nav = navigator as Navigator & { wakeLock?: { request: (type: 'screen') => Promise<any> } };
        if (nav.wakeLock && document.visibilityState === 'visible') {
            wakeLockSentinel = await nav.wakeLock.request('screen');
        }
    } catch {
        // Wake lock is progressive enhancement only
    }
}

function handleVisibilityWakeLock(): void {
    if (document.visibilityState === 'visible') {
        void acquireWakeLock();
    }
}

function extractApiError(err: any): string {
    return err?.response?.data?.message || err?.message || 'Request failed';
}

async function runOrderAction(uuid: string, fn: () => Promise<void>): Promise<void> {
    busyOrderUuid.value = uuid;
    errorMessage.value = '';
    try {
        await fn();
        await polling.runOnce();
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        busyOrderUuid.value = null;
    }
}

async function runItemAction(itemId: number, fn: () => Promise<void>): Promise<void> {
    busyItemId.value = itemId;
    errorMessage.value = '';
    try {
        await fn();
        await polling.runOnce();
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        busyItemId.value = null;
    }
}

function handleConfirmOrder(uuid: string): void {
    void runOrderAction(uuid, () => kitchenService.confirmOrder(uuid));
}

function handleStartOrder(uuid: string): void {
    void runOrderAction(uuid, () => kitchenService.startOrder(uuid));
}

function handleReadyOrder(uuid: string, overrideIncomplete: boolean): void {
    void runOrderAction(uuid, () => kitchenService.markOrderReady(uuid, overrideIncomplete));
}

function handleDeliverOrder(uuid: string): void {
    void runOrderAction(uuid, () => kitchenService.deliverOrder(uuid));
}

function openCancelDialog(uuid: string): void {
    cancelTargetUuid.value = uuid;
    cancelReason.value = '';
}

async function submitCancelOrder(): Promise<void> {
    if (!cancelTargetUuid.value || !cancelReason.value.trim()) return;
    const target = cancelTargetUuid.value;
    const reason = cancelReason.value.trim();
    cancelTargetUuid.value = null;
    await runOrderAction(target, () => kitchenService.cancelOrder(target, reason));
}

function handleStartItem(itemId: number): void {
    void runItemAction(itemId, () => kitchenService.startItem(itemId));
}

function handleCompleteItem(itemId: number): void {
    void runItemAction(itemId, () => kitchenService.completeItem(itemId));
}

function handleReopenItem(itemId: number): void {
    void runItemAction(itemId, () => kitchenService.reopenItem(itemId));
}

async function openStationsManager(): Promise<void> {
    showStationsModal.value = true;
    await loadStationsAndCatalog();
}

async function loadStationsAndCatalog(): Promise<void> {
    try {
        const stationsRes = await kitchenService.listStations();
        manageStations.value = stationsRes;

        if (hasPerm('catalog.manage')) {
            const [catsRes, prodsRes] = await Promise.all([
                api.get('/restaurant/categories'),
                api.get('/restaurant/products', { params: { per_page: 100 } }),
            ]);
            catalogCategories.value = catsRes.data.data || [];
            catalogProducts.value = prodsRes.data.data || [];
        } else {
            catalogCategories.value = stationsRes.flatMap((s) =>
                (s.categories || []).map((c) => ({ ...c, kitchen_station_id: c.kitchen_station_id ?? s.id }))
            );
            catalogProducts.value = stationsRes.flatMap((s) =>
                (s.products || []).map((p) => ({ ...p, kitchen_station_id: p.kitchen_station_id ?? s.id }))
            );
        }

        if (stationsRes.length && !editingStationUuid.value) {
            selectStationForAssignment(stationsRes[0]);
        }
    } catch (err) {
        errorMessage.value = extractApiError(err);
    }
}

function selectStationForAssignment(station: KitchenStationManageRecord): void {
    editingStationUuid.value = station.uuid;
    selectedAssignCategoryIds.value = catalogCategories.value
        .filter((c) => c.kitchen_station_id === station.id)
        .map((c) => c.id);
    selectedAssignProductIds.value = catalogProducts.value
        .filter((p) => p.kitchen_station_id === station.id)
        .map((p) => p.id);
}

async function createStation(): Promise<void> {
    if (!newStationForm.value.code.trim() || !newStationForm.value.name_en.trim()) return;
    stationSaving.value = true;
    try {
        await kitchenService.createStation({
            code: newStationForm.value.code.trim().toUpperCase(),
            name: {
                en: newStationForm.value.name_en.trim(),
                fr: newStationForm.value.name_fr.trim() || newStationForm.value.name_en.trim(),
                ar: newStationForm.value.name_ar.trim() || newStationForm.value.name_en.trim(),
            },
            color: newStationForm.value.color,
            is_active: true,
        });
        newStationForm.value = { code: '', name_en: '', name_fr: '', name_ar: '', color: '#3B82F6' };
        await loadStationsAndCatalog();
        await polling.runOnce();
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        stationSaving.value = false;
    }
}

async function toggleStationActive(st: KitchenStationManageRecord): Promise<void> {
    stationSaving.value = true;
    try {
        await kitchenService.updateStation(st.uuid, { is_active: !st.is_active });
        await loadStationsAndCatalog();
        await polling.runOnce();
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        stationSaving.value = false;
    }
}

async function removeStation(st: KitchenStationManageRecord): Promise<void> {
    stationSaving.value = true;
    try {
        await kitchenService.deleteStation(st.uuid);
        if (editingStationUuid.value === st.uuid) {
            editingStationUuid.value = null;
        }
        await loadStationsAndCatalog();
        await polling.runOnce();
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        stationSaving.value = false;
    }
}

async function saveStationAssignments(): Promise<void> {
    if (!editingStationUuid.value) return;
    stationSaving.value = true;
    try {
        await kitchenService.assignStationItems(
            editingStationUuid.value,
            selectedAssignCategoryIds.value,
            selectedAssignProductIds.value
        );
        await loadStationsAndCatalog();
        await polling.runOnce();
    } catch (err) {
        errorMessage.value = extractApiError(err);
    } finally {
        stationSaving.value = false;
    }
}

function localizedName(map: LocalizedText | undefined): string {
    if (!map) return '';
    const loc = locale.value as LocaleCode;
    return map[loc] || map.en || map.fr || map.ar || '';
}

onMounted(async () => {
    if (auth.isTenantAuthenticated && !auth.activeRestaurant) {
        try {
            await auth.fetchTenantContext();
        } catch {
            // Router / auth interceptors handle session expiry
        }
    }
    if (typeof document !== 'undefined') {
        document.addEventListener('fullscreenchange', syncFullscreenState);
        document.addEventListener('visibilitychange', handleVisibilityWakeLock);
    }
    void acquireWakeLock();
    polling.start();
});

onBeforeUnmount(() => {
    polling.stop();
    if (typeof document !== 'undefined') {
        document.removeEventListener('fullscreenchange', syncFullscreenState);
        document.removeEventListener('visibilitychange', handleVisibilityWakeLock);
    }
    if (wakeLockSentinel?.release) {
        void wakeLockSentinel.release().catch(() => {});
    }
});
</script>

<template>
    <div
        class="min-h-screen transition-colors"
        :class="darkMode ? 'dark bg-[#0F172A] text-slate-100' : 'bg-[#F8FAFC] text-[#0F172A]'"
    >
        <KitchenHeader
            :restaurant-name="restaurantName"
            :is-offline="polling.isOffline.value"
            :is-paused="polling.isPaused.value"
            :in-flight="polling.inFlight.value"
            :poll-seconds="Math.round(polling.baseMs.value / 1000)"
            :dark-mode="darkMode"
            :density="density"
            :is-fullscreen="isFullscreen"
            :fullscreen-supported="fullscreenSupported"
            :sound-enabled="sound.soundEnabled.value"
            :audio-unlocked="sound.audioUnlocked.value"
            :audio-supported="sound.audioSupported.value"
            :can-return-to-manager="canReturnToManager"
            :can-open-pos="canOpenPos"
            @toggle-sound="sound.toggle()"
            @toggle-theme="toggleTheme"
            @toggle-density="toggleDensity"
            @toggle-fullscreen="toggleFullscreen"
            @refresh-now="polling.runOnce()"
        />

        <main class="mx-auto max-w-[2400px] space-y-4 px-4 py-4 lg:px-6">
            <!-- Status / Alert Banners -->
            <div
                v-if="polling.isOffline.value"
                role="status"
                class="flex items-center justify-between gap-3 rounded-xl border border-red-500/45 bg-red-600/15 px-4 py-3 text-sm font-semibold text-red-500 dark:text-red-300"
            >
                <div class="flex items-center gap-2">
                    <WifiOff class="h-4 w-4 shrink-0" />
                    <span>{{ t('kds.status_offline') }}</span>
                </div>
                <button
                    type="button"
                    class="rounded-lg border border-red-500/40 px-3 py-1 text-xs font-bold hover:bg-red-600 hover:text-white"
                    @click="polling.runOnce()"
                >
                    {{ t('kds.refresh_now') }}
                </button>
            </div>

            <div
                v-if="errorMessage"
                role="alert"
                class="flex items-center justify-between gap-3 rounded-xl border border-red-500/45 bg-red-600/15 px-4 py-3 text-sm font-semibold text-red-500 dark:text-red-300"
            >
                <div class="flex items-center gap-2">
                    <AlertTriangle class="h-4 w-4 shrink-0" />
                    <span>{{ errorMessage }}</span>
                </div>
                <button type="button" @click="errorMessage = ''">
                    <X class="h-4 w-4" />
                </button>
            </div>

            <div
                v-if="fullscreenBanner"
                role="status"
                class="flex items-center justify-between gap-3 rounded-xl border border-amber-500/45 bg-amber-500/15 px-4 py-2.5 text-xs font-semibold text-amber-700 dark:text-amber-300"
            >
                <span>{{ fullscreenBanner }}</span>
                <button type="button" @click="fullscreenBanner = ''">
                    <X class="h-4 w-4" />
                </button>
            </div>

            <div
                v-if="alertBanner"
                role="status"
                aria-live="polite"
                class="flex items-center justify-between gap-3 rounded-xl border border-cyan-500/45 bg-cyan-500/15 px-4 py-2.5 text-sm font-semibold text-cyan-700 dark:text-cyan-200"
            >
                <div class="flex items-center gap-2">
                    <BellRing class="h-4 w-4 shrink-0" />
                    <span>{{ alertBanner.message }}</span>
                    <span v-if="alertBanner.orderNumber" class="font-mono font-extrabold">#{{ alertBanner.orderNumber }}</span>
                </div>
                <button type="button" @click="alertBanner = null">
                    <X class="h-4 w-4" />
                </button>
            </div>

            <!-- Statistics -->
            <KitchenStatistics
                v-if="board"
                :statistics="board.statistics"
                :avg-prep-seconds="metrics?.avg_item_prep_seconds"
                :dark-mode="darkMode"
            />

            <!-- Station Selector + Search + Stage Focus Controls -->
            <div class="space-y-3 rounded-2xl border p-3.5" :class="darkMode ? 'border-white/10 bg-slate-900/75' : 'border-(--ros-border) bg-white'">
                <KitchenStationSelector
                    :stations="board?.stations || []"
                    :selected-station-uuid="selectedStationUuid"
                    :can-manage-stations="canManageStations"
                    :dark-mode="darkMode"
                    @select="selectedStationUuid = $event"
                    @open-manage="openStationsManager"
                />

                <div class="flex flex-wrap items-center justify-between gap-2.5 border-t pt-3" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
                    <div class="relative min-w-56 flex-1 sm:max-w-xs">
                        <Search class="pointer-events-none absolute start-3 top-1/2 h-4 w-4 -translate-y-1/2 opacity-55" />
                        <input
                            v-model="ticketSearch"
                            type="search"
                            :placeholder="t('kds.search_placeholder')"
                            class="w-full rounded-xl border py-2 ps-9 pe-3 text-xs outline-none transition"
                            :class="darkMode ? 'border-slate-700 bg-slate-950 text-white focus:border-(--ros-primary)' : 'border-(--ros-border) bg-slate-50 text-slate-900 focus:border-(--ros-primary)'"
                        />
                    </div>

                    <div class="flex flex-wrap items-center gap-1.5">
                        <button
                            type="button"
                            class="rounded-xl border px-2.5 py-1.5 text-xs font-bold transition"
                            :class="
                                focusedColumn === null
                                    ? 'border-(--ros-primary) bg-(--ros-primary) text-white'
                                    : darkMode ? 'border-slate-700 bg-slate-800 text-slate-300' : 'border-slate-200 bg-slate-50 text-slate-700'
                            "
                            @click="focusedColumn = null"
                        >
                            {{ t('kds.view_all_columns') }}
                        </button>
                        <button
                            v-for="col in (['new', 'confirmed', 'preparing', 'ready'] as const)"
                            :key="col"
                            type="button"
                            class="rounded-xl border px-2.5 py-1.5 text-xs font-bold transition"
                            :class="
                                focusedColumn === col
                                    ? 'border-(--ros-primary) bg-(--ros-primary) text-white'
                                    : darkMode ? 'border-slate-700 bg-slate-800 text-slate-300' : 'border-slate-200 bg-slate-50 text-slate-700'
                            "
                            @click="focusedColumn = focusedColumn === col ? null : col"
                        >
                            {{ t(`kds.col_${col}`) }}
                        </button>
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <div class="inline-flex items-center gap-1.5">
                            <Filter class="h-3.5 w-3.5 opacity-60" />
                            <select
                                v-model="filterOrderType"
                                :aria-label="t('kds.filter_all_types')"
                                class="rounded-xl border px-3 py-2 text-xs font-semibold outline-none"
                                :class="darkMode ? 'border-slate-700 bg-slate-950 text-slate-100' : 'border-(--ros-border) bg-slate-50 text-slate-800'"
                            >
                                <option value="">{{ t('kds.filter_all_types') }}</option>
                                <option value="dine_in">{{ t('orders.type_dine_in') }}</option>
                                <option value="takeaway">{{ t('orders.type_takeaway') }}</option>
                                <option value="pickup">{{ t('orders.type_pickup') }}</option>
                            </select>
                        </div>

                        <select
                            v-model="filterPriority"
                            :aria-label="t('kds.filter_all_priorities')"
                            class="rounded-xl border px-3 py-2 text-xs font-semibold outline-none"
                            :class="darkMode ? 'border-slate-700 bg-slate-950 text-slate-100' : 'border-(--ros-border) bg-slate-50 text-slate-800'"
                        >
                            <option value="">{{ t('kds.filter_all_priorities') }}</option>
                            <option value="urgent">{{ t('kds.priority_urgent') }}</option>
                            <option value="high">{{ t('kds.priority_high') }}</option>
                            <option value="normal">{{ t('kds.priority_normal') }}</option>
                        </select>

                        <button
                            type="button"
                            class="inline-flex items-center gap-1.5 rounded-xl border px-3 py-2 text-xs font-semibold transition"
                            :class="
                                autoScroll
                                    ? 'border-(--ros-primary) bg-(--ros-primary) text-white'
                                    : darkMode
                                      ? 'border-slate-700 bg-slate-950 text-slate-200 hover:bg-slate-800'
                                      : 'border-(--ros-border) bg-slate-50 text-slate-700 hover:bg-slate-100'
                            "
                            @click="toggleAutoScroll"
                        >
                            <MonitorPlay class="h-3.5 w-3.5" />
                            <span>{{ t('kds.auto_scroll') }}</span>
                        </button>
                    </div>
                </div>

                <p class="text-[11px] font-medium opacity-65">{{ t('kds.pipeline_hint') }}</p>
            </div>

            <!-- Loading State -->
            <SkeletonLoader v-if="initialLoading" variant="kitchen" :dark="darkMode" />

            <!-- Main Kitchen Columns Board -->
            <KitchenBoard
                v-else-if="filteredColumns"
                :columns="filteredColumns"
                :focused-column="focusedColumn"
                :auto-scroll="autoScroll"
                :dark-mode="darkMode"
                :density="density"
                :can-operate-orders="canOperateOrders"
                :can-operate-items="canOperateItems"
                :can-reopen-items="canReopenItems"
                :can-override-ready="canOverrideReady"
                :can-cancel-orders="canCancelOrders"
                :server-offset-ms="serverOffsetMs"
                :busy-order-uuid="busyOrderUuid"
                :busy-item-id="busyItemId"
                @confirm-order="handleConfirmOrder"
                @start-order="handleStartOrder"
                @ready-order="handleReadyOrder"
                @deliver-order="handleDeliverOrder"
                @cancel-order="openCancelDialog"
                @start-item="handleStartItem"
                @complete-item="handleCompleteItem"
                @reopen-item="handleReopenItem"
            />
        </main>

        <!-- Cancel Order Confirmation Dialog -->
        <div
            v-if="cancelTargetUuid"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 p-4"
            role="dialog"
            aria-modal="true"
        >
            <div
                class="w-full max-w-md rounded-2xl border p-5 shadow-xl"
                :class="darkMode ? 'border-slate-800 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-900'"
            >
                <div class="flex items-center justify-between gap-3">
                    <h3 class="text-base font-bold">{{ t('kds.cancel_prompt') }}</h3>
                    <button type="button" @click="cancelTargetUuid = null">
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <textarea
                    v-model="cancelReason"
                    rows="3"
                    class="mt-3 w-full rounded-xl border p-3 text-sm outline-none"
                    :class="darkMode ? 'border-slate-700 bg-slate-950 text-white' : 'border-slate-300 bg-slate-50 text-slate-900'"
                />

                <div class="mt-4 flex justify-end gap-2">
                    <button
                        type="button"
                        class="rounded-xl border px-4 py-2 text-xs font-semibold"
                        :class="darkMode ? 'border-slate-700 text-slate-200' : 'border-slate-300 text-slate-700'"
                        @click="cancelTargetUuid = null"
                    >
                        {{ t('orders.action_cancel') }}
                    </button>
                    <button
                        type="button"
                        :disabled="!cancelReason.trim()"
                        class="rounded-xl bg-red-600 px-4 py-2 text-xs font-bold text-white hover:bg-red-500 disabled:opacity-50"
                        @click="submitCancelOrder"
                    >
                        {{ t('orders.action_cancel') }}
                    </button>
                </div>
            </div>
        </div>

        <!-- Station Management & Routing Modal -->
        <div
            v-if="showStationsModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 p-4"
            role="dialog"
            aria-modal="true"
        >
            <div
                class="max-h-[90vh] w-full max-w-4xl overflow-y-auto rounded-2xl border p-6 shadow-2xl"
                :class="darkMode ? 'border-slate-800 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-900'"
            >
                <div class="flex items-center justify-between border-b pb-3" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
                    <div class="flex items-center gap-2">
                        <Layers class="h-5 w-5 text-(--ros-primary)" />
                        <h3 class="text-lg font-bold">{{ t('kds.manage_stations') }}</h3>
                    </div>
                    <button type="button" @click="showStationsModal = false">
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <!-- Create Station Form -->
                <div class="mt-4 grid grid-cols-1 gap-2 rounded-xl border p-4 sm:grid-cols-6" :class="darkMode ? 'border-slate-800 bg-slate-950' : 'border-slate-200 bg-slate-50'">
                    <input
                        v-model="newStationForm.code"
                        type="text"
                        :placeholder="t('kds.station_code')"
                        class="rounded-lg border px-2.5 py-2 text-xs font-semibold uppercase"
                        :class="darkMode ? 'border-slate-700 bg-slate-900 text-white' : 'border-slate-300 bg-white'"
                    />
                    <input
                        v-model="newStationForm.name_en"
                        type="text"
                        :placeholder="t('kds.station_name_en')"
                        class="rounded-lg border px-2.5 py-2 text-xs"
                        :class="darkMode ? 'border-slate-700 bg-slate-900 text-white' : 'border-slate-300 bg-white'"
                    />
                    <input
                        v-model="newStationForm.name_fr"
                        type="text"
                        :placeholder="t('kds.station_name_fr')"
                        class="rounded-lg border px-2.5 py-2 text-xs"
                        :class="darkMode ? 'border-slate-700 bg-slate-900 text-white' : 'border-slate-300 bg-white'"
                    />
                    <input
                        v-model="newStationForm.name_ar"
                        type="text"
                        dir="rtl"
                        :placeholder="t('kds.station_name_ar')"
                        class="rounded-lg border px-2.5 py-2 text-xs"
                        :class="darkMode ? 'border-slate-700 bg-slate-900 text-white' : 'border-slate-300 bg-white'"
                    />
                    <input
                        v-model="newStationForm.color"
                        type="color"
                        :aria-label="t('kds.station_color')"
                        class="h-9 w-full cursor-pointer rounded-lg border"
                        :class="darkMode ? 'border-slate-700 bg-slate-900' : 'border-slate-300 bg-white'"
                    />
                    <button
                        type="button"
                        :disabled="stationSaving"
                        class="inline-flex items-center justify-center gap-1 rounded-lg bg-(--ros-primary) px-3 py-2 text-xs font-bold text-white hover:opacity-90 disabled:opacity-50"
                        @click="createStation"
                    >
                        <Plus class="h-3.5 w-3.5" />
                        <span>{{ t('kds.create_station') }}</span>
                    </button>
                </div>

                <!-- Station List & Assignment -->
                <div class="mt-5 grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <div class="space-y-2">
                        <div
                            v-for="st in manageStations"
                            :key="st.uuid"
                            class="flex items-center justify-between gap-2 rounded-xl border p-3 transition"
                            :class="[
                                editingStationUuid === st.uuid ? 'border-(--ros-primary)' : darkMode ? 'border-slate-800' : 'border-slate-200',
                                darkMode ? 'bg-slate-950' : 'bg-white',
                            ]"
                        >
                            <button
                                type="button"
                                class="flex flex-1 items-center gap-2 text-start"
                                @click="selectStationForAssignment(st)"
                            >
                                <span class="h-3 w-3 rounded-full" :style="{ backgroundColor: st.color }" />
                                <div>
                                    <p class="text-sm font-bold">{{ localizedName(st.name) || st.code }}</p>
                                    <p class="text-[11px] opacity-65">
                                        {{ st.code }}
                                        <span v-if="st.is_default">· {{ t('kds.station_default') }}</span>
                                    </p>
                                </div>
                            </button>

                            <div class="flex items-center gap-1.5">
                                <button
                                    type="button"
                                    :disabled="st.is_default || stationSaving"
                                    class="rounded-lg border px-2 py-1 text-[11px] font-bold"
                                    :class="st.is_active ? 'border-emerald-500/40 text-emerald-500' : 'border-slate-500/40 text-slate-400'"
                                    @click="toggleStationActive(st)"
                                >
                                    {{ st.is_active ? t('tables.active') : t('tables.inactive') }}
                                </button>
                                <button
                                    v-if="!st.is_default"
                                    type="button"
                                    :disabled="stationSaving"
                                    class="rounded-lg border border-red-500/40 p-1.5 text-red-500 hover:bg-red-600 hover:text-white"
                                    @click="removeStation(st)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>
                    </div>

                    <div v-if="editingStationUuid" class="space-y-3 rounded-xl border p-4" :class="darkMode ? 'border-slate-800 bg-slate-950' : 'border-slate-200 bg-slate-50'">
                        <h4 class="text-sm font-bold">{{ t('kds.assign_items') }}</h4>

                        <div>
                            <p class="mb-1.5 text-xs font-semibold opacity-70">{{ t('rest.nav.catalog') }}</p>
                            <div class="max-h-36 space-y-1 overflow-y-auto pr-1">
                                <label
                                    v-for="cat in catalogCategories"
                                    :key="`c-${cat.id}`"
                                    class="flex items-center gap-2 text-xs"
                                >
                                    <input
                                        v-model="selectedAssignCategoryIds"
                                        type="checkbox"
                                        :value="cat.id"
                                        class="rounded"
                                    />
                                    <span>{{ localizedName(cat.name) }}</span>
                                </label>
                            </div>
                        </div>

                        <div>
                            <div class="max-h-40 space-y-1 overflow-y-auto border-t pt-2 pr-1" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
                                <label
                                    v-for="prod in catalogProducts"
                                    :key="`p-${prod.id}`"
                                    class="flex items-center gap-2 text-xs"
                                >
                                    <input
                                        v-model="selectedAssignProductIds"
                                        type="checkbox"
                                        :value="prod.id"
                                        class="rounded"
                                    />
                                    <span>{{ localizedName(prod.name) }}</span>
                                </label>
                            </div>
                        </div>

                        <button
                            type="button"
                            :disabled="stationSaving"
                            class="inline-flex items-center gap-1.5 rounded-xl bg-(--ros-primary) px-4 py-2 text-xs font-bold text-white hover:opacity-90 disabled:opacity-50"
                            @click="saveStationAssignments"
                        >
                            <CheckCircle2 class="h-3.5 w-3.5" />
                            <span>{{ t('kds.save_assignments') }}</span>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>
