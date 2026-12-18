<script setup lang="ts">
import { onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import {
    Ban,
    Check,
    CheckCircle2,
    Copy,
    Download,
    ExternalLink,
    Plus,
    Printer,
    QrCode,
    RefreshCw,
    X,
    XCircle,
} from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import { api } from '@/services/api';
import { useAuthStore } from '@/stores/auth';
import type { MenuSummary, QrCodeRecord, RestaurantTableRecord } from '@/types';

const { t, locale } = useI18n();
const auth = useAuthStore();

const qrCodes = ref<QrCodeRecord[]>([]);
const tables = ref<RestaurantTableRecord[]>([]);
const menus = ref<MenuSummary[]>([]);
const loading = ref(true);
const error = ref<string | null>(null);
const showCreateModal = ref(false);
const printTarget = ref<QrCodeRecord | null>(null);
const copiedId = ref<number | null>(null);
const submitting = ref(false);

const form = reactive({
    qr_type: 'table' as QrCodeRecord['qr_type'],
    label: '',
    table_id: '',
    menu_id: '',
});

function svgDataUri(svg: string | undefined): string {
    if (!svg) return '';
    return `data:image/svg+xml;utf8,${encodeURIComponent(svg)}`;
}

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const [qrRes, tableRes, menuRes] = await Promise.all([
            api.get('/restaurant/qr-codes'),
            api.get('/restaurant/tables'),
            api.get('/restaurant/menus'),
        ]);
        qrCodes.value = qrRes.data.data || [];
        tables.value = tableRes.data.data || [];
        menus.value = menuRes.data.data || [];
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to load QR codes.';
    } finally {
        loading.value = false;
    }
}

async function createQr(): Promise<void> {
    if (submitting.value) return;
    submitting.value = true;
    error.value = null;
    try {
        await api.post('/restaurant/qr-codes', {
            qr_type: form.qr_type,
            label: form.label.trim(),
            table_id: form.qr_type === 'table' && form.table_id ? Number(form.table_id) : undefined,
            menu_id: form.menu_id ? Number(form.menu_id) : undefined,
        });
        showCreateModal.value = false;
        form.label = '';
        form.table_id = '';
        form.menu_id = '';
        await load();
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to create QR code.';
    } finally {
        submitting.value = false;
    }
}

async function regenerateQr(qr: QrCodeRecord): Promise<void> {
    error.value = null;
    try {
        await api.post(`/restaurant/qr-codes/${qr.id}/regenerate`);
        await load();
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to regenerate token.';
    }
}

async function revokeQr(qr: QrCodeRecord): Promise<void> {
    error.value = null;
    try {
        await api.post(`/restaurant/qr-codes/${qr.id}/revoke`);
        await load();
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to revoke QR code.';
    }
}

async function downloadFile(qr: QrCodeRecord, format: 'svg' | 'png'): Promise<void> {
    error.value = null;
    try {
        const res = await api.get(`/restaurant/qr-codes/${qr.id}/download`, {
            params: { format },
            responseType: 'blob',
        });
        const blobUrl = URL.createObjectURL(res.data);
        const link = document.createElement('a');
        link.href = blobUrl;
        link.download = `qr-${qr.qr_type}-${qr.uuid}.${format}`;
        document.body.appendChild(link);
        link.click();
        link.remove();
        URL.revokeObjectURL(blobUrl);
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Failed to download QR asset.';
    }
}

async function copyUrl(qr: QrCodeRecord): Promise<void> {
    const url = qr.public_url || `${window.location.origin}/q/${qr.token}`;
    try {
        await navigator.clipboard.writeText(url);
        copiedId.value = qr.id;
        setTimeout(() => {
            copiedId.value = null;
        }, 1800);
    } catch {
        error.value = null;
    }
}

function triggerPrint(): void {
    window.print();
}

onMounted(load);
</script>

<template>
    <RestaurantLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-(--ros-text-primary) dark:text-white">
                        {{ t('qr.title') }}
                    </h1>
                    <p class="mt-1 text-sm text-(--ros-text-secondary) dark:text-slate-400">
                        {{ t('qr.subtitle') }}
                    </p>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl bg-(--ros-primary) px-4 py-2.5 text-sm font-semibold text-white hover:bg-(--ros-primary-hover)"
                    @click="showCreateModal = true"
                >
                    <Plus class="h-4 w-4" />
                    {{ t('qr.create_qr') }}
                </button>
            </div>

            <div
                v-if="error"
                class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm font-medium text-red-700 dark:text-red-300"
            >
                {{ error }}
            </div>

            <div v-if="loading" class="grid grid-cols-1 gap-4 md:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="i in 3"
                    :key="i"
                    class="h-64 animate-pulse rounded-2xl border border-(--ros-border) bg-white dark:border-slate-800 dark:bg-slate-900"
                />
            </div>

            <div
                v-else-if="qrCodes.length === 0"
                class="rounded-2xl border border-dashed border-(--ros-border) bg-white p-12 text-center dark:border-slate-800 dark:bg-slate-900"
            >
                <QrCode class="mx-auto h-10 w-10 text-(--ros-text-secondary)" />
                <p class="mt-3 text-sm font-medium text-(--ros-text-secondary)">{{ t('qr.empty') }}</p>
            </div>

            <div v-else class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                <article
                    v-for="qr in qrCodes"
                    :key="qr.id"
                    class="flex flex-col justify-between rounded-2xl border border-(--ros-border) bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900"
                    :class="!qr.is_active ? 'opacity-70' : ''"
                >
                    <div class="flex items-start gap-4">
                        <div class="h-24 w-24 shrink-0 overflow-hidden rounded-xl border border-(--ros-border) bg-white p-1.5">
                            <img
                                v-if="qr.svg_preview"
                                :src="svgDataUri(qr.svg_preview)"
                                :alt="qr.label"
                                class="h-full w-full object-contain"
                            />
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center justify-between gap-1.5">
                                <span class="text-[11px] font-bold uppercase tracking-wider text-(--ros-primary)">
                                    {{ t(`qr.type_${qr.qr_type}`) }}
                                </span>
                                <span
                                    class="inline-flex items-center gap-1 rounded-full border px-2 py-0.5 text-[10px] font-semibold"
                                    :class="
                                        qr.is_active
                                            ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700'
                                            : 'border-red-500/30 bg-red-500/10 text-red-700'
                                    "
                                >
                                    <CheckCircle2 v-if="qr.is_active" class="h-3 w-3" />
                                    <XCircle v-else class="h-3 w-3" />
                                    {{ qr.is_active ? t('qr.active') : t('qr.revoked') }}
                                </span>
                            </div>

                            <h2 class="mt-1 truncate text-base font-bold text-(--ros-text-primary) dark:text-white">
                                {{ qr.label }}
                            </h2>

                            <p v-if="qr.table" class="text-xs text-(--ros-text-secondary)">
                                {{ qr.table.code }} — {{ qr.table.name?.[locale] || qr.table.name?.en }}
                            </p>
                            <p v-if="qr.menu" class="text-xs text-(--ros-text-secondary)">
                                /{{ qr.menu.slug }}
                            </p>
                            <p class="mt-1 text-xs font-semibold text-(--ros-text-secondary)">
                                {{ qr.scan_count }} {{ t('qr.scans') }}
                            </p>
                        </div>
                    </div>

                    <div class="mt-4 flex flex-wrap gap-2 border-t border-(--ros-border) pt-3 dark:border-slate-800">
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 rounded-lg border border-(--ros-border) px-2.5 py-1.5 text-xs font-semibold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800"
                            @click="downloadFile(qr, 'svg')"
                        >
                            <Download class="h-3.5 w-3.5" /> {{ t('qr.download_svg') }}
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 rounded-lg border border-(--ros-border) px-2.5 py-1.5 text-xs font-semibold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800"
                            @click="downloadFile(qr, 'png')"
                        >
                            <Download class="h-3.5 w-3.5" /> {{ t('qr.download_png') }}
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 rounded-lg border border-(--ros-border) px-2.5 py-1.5 text-xs font-semibold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800"
                            @click="printTarget = qr"
                        >
                            <Printer class="h-3.5 w-3.5" /> {{ t('qr.print_label') }}
                        </button>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 rounded-lg border border-(--ros-border) px-2.5 py-1.5 text-xs font-semibold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800"
                            @click="copyUrl(qr)"
                        >
                            <Check v-if="copiedId === qr.id" class="h-3.5 w-3.5 text-emerald-600" />
                            <Copy v-else class="h-3.5 w-3.5" />
                            {{ copiedId === qr.id ? t('qr.copied') : t('qr.copy_url') }}
                        </button>
                        <RouterLink
                            v-if="qr.is_active"
                            :to="`/q/${qr.token}`"
                            target="_blank"
                            class="inline-flex items-center gap-1 rounded-lg border border-(--ros-border) px-2.5 py-1.5 text-xs font-semibold hover:bg-slate-50 dark:border-slate-700 dark:hover:bg-slate-800"
                        >
                            <ExternalLink class="h-3.5 w-3.5" /> {{ t('qr.open_link') }}
                        </RouterLink>
                        <button
                            type="button"
                            class="inline-flex items-center gap-1 rounded-lg border border-(--ros-border) px-2.5 py-1.5 text-xs font-semibold text-amber-700 hover:bg-amber-50 dark:border-slate-700"
                            @click="regenerateQr(qr)"
                        >
                            <RefreshCw class="h-3.5 w-3.5" /> {{ t('qr.regenerate') }}
                        </button>
                        <button
                            v-if="qr.is_active"
                            type="button"
                            class="inline-flex items-center gap-1 rounded-lg border border-red-500/30 px-2.5 py-1.5 text-xs font-semibold text-red-600 hover:bg-red-500/10"
                            @click="revokeQr(qr)"
                        >
                            <Ban class="h-3.5 w-3.5" /> {{ t('qr.revoke') }}
                        </button>
                    </div>
                </article>
            </div>
        </div>

        <!-- CREATE QR MODAL -->
        <div v-if="showCreateModal" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4" role="dialog" aria-modal="true">
            <form
                class="w-full max-w-md rounded-2xl border border-(--ros-border) bg-white p-6 shadow-2xl dark:border-slate-800 dark:bg-slate-900"
                @submit.prevent="createQr"
            >
                <div class="flex items-center justify-between border-b border-(--ros-border) pb-3 dark:border-slate-800">
                    <h2 class="text-base font-bold">{{ t('qr.create_qr') }}</h2>
                    <button type="button" @click="showCreateModal = false"><X class="h-5 w-5 text-slate-400" /></button>
                </div>

                <div class="mt-4 space-y-3">
                    <div>
                        <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('qr.qr_type') }}</label>
                        <select v-model="form.qr_type" class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                            <option value="table">{{ t('qr.type_table') }}</option>
                            <option value="restaurant">{{ t('qr.type_restaurant') }}</option>
                            <option value="takeaway">{{ t('qr.type_takeaway') }}</option>
                            <option value="campaign">{{ t('qr.type_campaign') }}</option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('qr.label') }} *</label>
                        <input v-model="form.label" required minlength="2" class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800" />
                    </div>

                    <div v-if="form.qr_type === 'table'">
                        <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('qr.target_table') }} *</label>
                        <select v-model="form.table_id" required class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                            <option value="" disabled>--</option>
                            <option v-for="tb in tables" :key="tb.id" :value="String(tb.id)">
                                {{ tb.code }} — {{ tb.name?.[locale] || tb.name?.en }}
                            </option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('qr.target_menu') }}</label>
                        <select v-model="form.menu_id" class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                            <option value="">{{ t('qr.any_default_menu') }}</option>
                            <option v-for="m in menus" :key="m.id" :value="String(m.id)">
                                {{ m.name?.[locale] || m.name?.en || m.slug }}
                            </option>
                        </select>
                    </div>
                </div>

                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="rounded-xl border border-(--ros-border) px-4 py-2 text-xs font-semibold" @click="showCreateModal = false">
                        {{ t('common.cancel') }}
                    </button>
                    <button type="submit" :disabled="submitting" class="rounded-xl bg-(--ros-primary) px-4 py-2 text-xs font-semibold text-white">
                        {{ t('qr.create_qr') }}
                    </button>
                </div>
            </form>
        </div>

        <!-- PRINTABLE TABLE / QR CARD MODAL -->
        <div v-if="printTarget" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/70 p-4" role="dialog" aria-modal="true">
            <div class="w-full max-w-sm rounded-2xl border border-(--ros-border) bg-white p-6 text-center shadow-2xl">
                <p class="text-xs font-bold uppercase tracking-widest text-(--ros-primary)">
                    {{ auth.activeRestaurant?.name }}
                </p>
                <h2 class="mt-1 text-xl font-bold text-slate-900">{{ printTarget.label }}</h2>
                <p v-if="printTarget.table" class="mt-0.5 font-mono text-xs font-semibold text-slate-600">
                    {{ printTarget.table.code }} {{ printTarget.table.zone ? `· ${printTarget.table.zone}` : '' }}
                </p>
                <div class="mx-auto my-5 flex h-56 w-56 items-center justify-center rounded-2xl border border-slate-200 bg-white p-3">
                    <img
                        v-if="printTarget.svg_preview"
                        :src="svgDataUri(printTarget.svg_preview)"
                        :alt="printTarget.label"
                        class="h-full w-full object-contain"
                    />
                </div>
                <p class="text-xs text-slate-600">{{ t('qr.scan_prompt') }}</p>

                <div class="mt-6 flex justify-center gap-2 print:hidden">
                    <button type="button" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700" @click="printTarget = null">
                        {{ t('common.cancel') }}
                    </button>
                    <button type="button" class="inline-flex items-center gap-1.5 rounded-xl bg-(--ros-primary) px-4 py-2 text-xs font-semibold text-white" @click="triggerPrint">
                        <Printer class="h-3.5 w-3.5" /> {{ t('qr.print_now') }}
                    </button>
                </div>
            </div>
        </div>
    </RestaurantLayout>
</template>
