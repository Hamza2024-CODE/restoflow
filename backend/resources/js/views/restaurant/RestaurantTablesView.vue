<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import {
    Armchair,
    CheckCircle2,
    Clock,
    Edit3,
    Plus,
    QrCode,
    Trash2,
    Users,
    X,
    XCircle,
} from 'lucide-vue-next';
import RestaurantLayout from '@/components/RestaurantLayout.vue';
import { api } from '@/services/api';
import type { LocalizedText, RestaurantTableRecord } from '@/types';

const { t, locale } = useI18n();

const tables = ref<RestaurantTableRecord[]>([]);
const zones = ref<string[]>([]);
const quotaUsage = ref<{ tables: number; max_tables: number }>({ tables: 0, max_tables: 0 });
const filterZone = ref('');
const filterStatus = ref('');
const loading = ref(true);
const submitting = ref(false);
const error = ref<string | null>(null);
const message = ref<string | null>(null);

const showModal = ref(false);
const editingId = ref<number | null>(null);
const deleteTarget = ref<RestaurantTableRecord | null>(null);

const form = reactive({
    code: '',
    zone: 'Main Dining',
    name_en: '',
    name_fr: '',
    name_ar: '',
    capacity: 4,
    status: 'available' as RestaurantTableRecord['status'],
    is_active: true,
});

function pickLocalized(map: LocalizedText | null | undefined, fallback = ''): string {
    if (!map) return fallback;
    return map[locale.value] || map.en || map.fr || map.ar || fallback;
}

const filteredTables = computed(() =>
    tables.value.filter((tb) => {
        if (filterZone.value && tb.zone !== filterZone.value) return false;
        if (filterStatus.value && tb.status !== filterStatus.value) return false;
        return true;
    })
);

async function load(): Promise<void> {
    loading.value = true;
    error.value = null;
    try {
        const res = await api.get('/restaurant/tables');
        tables.value = res.data.data || [];
        zones.value = res.data.zones || [];
        quotaUsage.value = {
            tables: res.data.quotas?.usage?.tables ?? tables.value.length,
            max_tables: res.data.quotas?.limits?.max_tables ?? 8,
        };
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to load floor tables.';
    } finally {
        loading.value = false;
    }
}

function openCreate(): void {
    editingId.value = null;
    form.code = '';
    form.zone = 'Main Dining';
    form.name_en = '';
    form.name_fr = '';
    form.name_ar = '';
    form.capacity = 4;
    form.status = 'available';
    form.is_active = true;
    showModal.value = true;
}

function openEdit(tb: RestaurantTableRecord): void {
    editingId.value = tb.id;
    form.code = tb.code;
    form.zone = tb.zone || '';
    form.name_en = tb.name?.en || '';
    form.name_fr = tb.name?.fr || '';
    form.name_ar = tb.name?.ar || '';
    form.capacity = tb.capacity;
    form.status = tb.status;
    form.is_active = tb.is_active;
    showModal.value = true;
}

async function saveTable(): Promise<void> {
    if (submitting.value) return;
    submitting.value = true;
    error.value = null;
    message.value = null;
    const payload = {
        code: form.code.trim(),
        zone: form.zone.trim() || null,
        name: {
            en: form.name_en.trim() || form.code.trim(),
            fr: form.name_fr.trim() || undefined,
            ar: form.name_ar.trim() || undefined,
        },
        capacity: Number(form.capacity) || 4,
        status: form.status,
        is_active: form.is_active,
    };

    try {
        if (editingId.value) {
            await api.patch(`/restaurant/tables/${editingId.value}`, payload);
        } else {
            await api.post('/restaurant/tables', payload);
        }
        showModal.value = false;
        await load();
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to save table.';
    } finally {
        submitting.value = false;
    }
}

async function quickStatus(tb: RestaurantTableRecord, status: RestaurantTableRecord['status']): Promise<void> {
    error.value = null;
    try {
        await api.patch(`/restaurant/tables/${tb.id}`, { status });
        await load();
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Failed to update status.';
    }
}

async function toggleActive(tb: RestaurantTableRecord): Promise<void> {
    error.value = null;
    try {
        await api.patch(`/restaurant/tables/${tb.id}`, { is_active: !tb.is_active });
        await load();
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Failed to update table availability.';
    }
}

async function confirmDelete(): Promise<void> {
    if (!deleteTarget.value) return;
    error.value = null;
    try {
        await api.delete(`/restaurant/tables/${deleteTarget.value.id}`);
        deleteTarget.value = null;
        await load();
    } catch (e: any) {
        error.value = e?.response?.data?.message || 'Unable to delete table.';
    }
}

onMounted(load);
</script>

<template>
    <RestaurantLayout>
        <div class="space-y-6">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div>
                    <h1 class="text-2xl font-bold tracking-tight text-(--ros-text-primary) dark:text-white">
                        {{ t('tables.title') }}
                    </h1>
                    <p class="mt-1 text-sm text-(--ros-text-secondary) dark:text-slate-400">
                        {{ t('tables.subtitle') }}
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    <RouterLink
                        to="/app/qr-codes"
                        class="inline-flex items-center gap-2 rounded-xl border border-(--ros-border) px-4 py-2.5 text-sm font-semibold text-(--ros-text-primary) hover:bg-slate-50 dark:border-slate-700 dark:text-slate-200 dark:hover:bg-slate-800"
                    >
                        <QrCode class="h-4 w-4 text-(--ros-primary)" />
                        {{ t('rest.nav.qr_codes') }}
                    </RouterLink>
                    <button
                        type="button"
                        class="inline-flex items-center gap-2 rounded-xl bg-(--ros-primary) px-4 py-2.5 text-sm font-semibold text-white hover:bg-(--ros-primary-hover)"
                        @click="openCreate"
                    >
                        <Plus class="h-4 w-4" />
                        {{ t('tables.create_table') }}
                    </button>
                </div>
            </div>

            <div
                v-if="error"
                class="rounded-xl border border-red-500/30 bg-red-500/10 px-4 py-3 text-sm font-medium text-red-700 dark:text-red-300"
            >
                {{ error }}
            </div>

            <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-(--ros-border) bg-white p-4 dark:border-slate-800 dark:bg-slate-900">
                <div class="flex flex-wrap items-center gap-3">
                    <select
                        v-model="filterZone"
                        class="rounded-xl border border-(--ros-border) px-3 py-2 text-xs font-medium dark:border-slate-700 dark:bg-slate-800"
                    >
                        <option value="">{{ t('tables.all_zones') }}</option>
                        <option v-for="z in zones" :key="z" :value="z">{{ z }}</option>
                    </select>
                    <select
                        v-model="filterStatus"
                        class="rounded-xl border border-(--ros-border) px-3 py-2 text-xs font-medium dark:border-slate-700 dark:bg-slate-800"
                    >
                        <option value="">{{ t('orders.all_statuses') }}</option>
                        <option value="available">{{ t('tables.status_available') }}</option>
                        <option value="occupied">{{ t('tables.status_occupied') }}</option>
                        <option value="reserved">{{ t('tables.status_reserved') }}</option>
                        <option value="disabled">{{ t('tables.status_disabled') }}</option>
                    </select>
                </div>
                <span class="text-xs font-semibold text-(--ros-text-secondary)">
                    {{ t('tables.quota_usage') }}: {{ quotaUsage.tables }} / {{ quotaUsage.max_tables }}
                </span>
            </div>

            <div v-if="loading" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                <div
                    v-for="i in 3"
                    :key="i"
                    class="h-44 animate-pulse rounded-2xl border border-(--ros-border) bg-white dark:border-slate-800 dark:bg-slate-900"
                />
            </div>

            <div
                v-else-if="filteredTables.length === 0"
                class="rounded-2xl border border-dashed border-(--ros-border) bg-white p-12 text-center dark:border-slate-800 dark:bg-slate-900"
            >
                <Armchair class="mx-auto h-10 w-10 text-(--ros-text-secondary)" />
                <p class="mt-3 text-sm font-medium text-(--ros-text-secondary)">{{ t('tables.empty') }}</p>
            </div>

            <div v-else class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
                <article
                    v-for="tb in filteredTables"
                    :key="tb.id"
                    class="flex flex-col justify-between rounded-2xl border border-(--ros-border) bg-white p-5 shadow-2xs dark:border-slate-800 dark:bg-slate-900"
                    :class="!tb.is_active ? 'opacity-70' : ''"
                >
                    <div>
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="rounded-lg bg-slate-100 px-2 py-0.5 font-mono text-xs font-bold dark:bg-slate-800">
                                        {{ tb.code }}
                                    </span>
                                    <span
                                        v-if="tb.zone"
                                        class="text-xs font-medium text-(--ros-text-secondary)"
                                    >
                                        {{ tb.zone }}
                                    </span>
                                </div>
                                <h2 class="mt-1.5 text-base font-bold text-(--ros-text-primary) dark:text-white">
                                    {{ pickLocalized(tb.name, tb.code) }}
                                </h2>
                            </div>

                            <span
                                class="inline-flex items-center gap-1 rounded-full border px-2.5 py-0.5 text-[11px] font-semibold"
                                :class="{
                                    'border-emerald-500/30 bg-emerald-500/10 text-emerald-700': tb.status === 'available',
                                    'border-amber-500/30 bg-amber-500/10 text-amber-700': tb.status === 'occupied',
                                    'border-cyan-500/30 bg-cyan-500/10 text-cyan-700': tb.status === 'reserved',
                                    'border-red-500/30 bg-red-500/10 text-red-700': tb.status === 'disabled',
                                }"
                            >
                                <CheckCircle2 v-if="tb.status === 'available'" class="h-3 w-3" />
                                <Clock v-else-if="tb.status === 'occupied' || tb.status === 'reserved'" class="h-3 w-3" />
                                <XCircle v-else class="h-3 w-3" />
                                {{ t(`tables.status_${tb.status}`) }}
                            </span>
                        </div>

                        <div class="mt-3 flex flex-wrap gap-4 text-xs text-(--ros-text-secondary)">
                            <span class="inline-flex items-center gap-1">
                                <Users class="h-3.5 w-3.5" /> {{ tb.capacity }} {{ t('tables.capacity') }}
                            </span>
                            <span class="inline-flex items-center gap-1">
                                <QrCode class="h-3.5 w-3.5" /> {{ tb.active_qr_count ?? 0 }} {{ t('tables.linked_qrs') }}
                            </span>
                        </div>
                    </div>

                    <div class="mt-4 flex flex-wrap items-center justify-between gap-2 border-t border-(--ros-border) pt-3 dark:border-slate-800">
                        <div class="flex items-center gap-1.5">
                            <select
                                :value="tb.status"
                                class="rounded-lg border border-(--ros-border) px-2 py-1 text-[11px] font-semibold dark:border-slate-700 dark:bg-slate-800"
                                @change="quickStatus(tb, ($event.target as HTMLSelectElement).value as any)"
                            >
                                <option value="available">{{ t('tables.status_available') }}</option>
                                <option value="occupied">{{ t('tables.status_occupied') }}</option>
                                <option value="reserved">{{ t('tables.status_reserved') }}</option>
                                <option value="disabled">{{ t('tables.status_disabled') }}</option>
                            </select>

                            <button
                                type="button"
                                class="rounded-lg border px-2 py-1 text-[11px] font-semibold"
                                :class="
                                    tb.is_active
                                        ? 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700'
                                        : 'border-slate-400/40 text-slate-500'
                                "
                                @click="toggleActive(tb)"
                            >
                                {{ tb.is_active ? t('tables.active') : t('tables.inactive') }}
                            </button>
                        </div>

                        <div class="flex items-center gap-1">
                            <button
                                type="button"
                                class="rounded-lg p-1.5 text-slate-500 hover:bg-slate-100 dark:hover:bg-slate-800"
                                @click="openEdit(tb)"
                            >
                                <Edit3 class="h-4 w-4" />
                            </button>
                            <button
                                type="button"
                                class="rounded-lg p-1.5 text-red-600 hover:bg-red-500/10"
                                @click="deleteTarget = tb"
                            >
                                <Trash2 class="h-4 w-4" />
                            </button>
                        </div>
                    </div>
                </article>
            </div>
        </div>

        <!-- CREATE/EDIT TABLE MODAL -->
        <div v-if="showModal" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4" role="dialog" aria-modal="true">
            <form
                class="w-full max-w-lg rounded-2xl border border-(--ros-border) bg-white p-6 shadow-2xl dark:border-slate-800 dark:bg-slate-900"
                @submit.prevent="saveTable"
            >
                <div class="flex items-center justify-between border-b border-(--ros-border) pb-3 dark:border-slate-800">
                    <h2 class="text-base font-bold">{{ editingId ? t('tables.edit_table') : t('tables.create_table') }}</h2>
                    <button type="button" @click="showModal = false"><X class="h-5 w-5 text-slate-400" /></button>
                </div>

                <div class="mt-4 space-y-3">
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('tables.code') }} *</label>
                            <input v-model="form.code" required placeholder="T-05" class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('tables.zone') }}</label>
                            <input v-model="form.zone" placeholder="Main Dining" class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800" />
                        </div>
                    </div>

                    <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('tables.name_en') }} *</label>
                            <input v-model="form.name_en" required class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-800" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('tables.name_fr') }}</label>
                            <input v-model="form.name_fr" class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-800" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('tables.name_ar') }}</label>
                            <input v-model="form.name_ar" dir="rtl" class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-xs dark:border-slate-700 dark:bg-slate-800" />
                        </div>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('tables.capacity') }}</label>
                            <input v-model.number="form.capacity" type="number" min="1" max="30" class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800" />
                        </div>
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('tables.status') }}</label>
                            <select v-model="form.status" class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm dark:border-slate-700 dark:bg-slate-800">
                                <option value="available">{{ t('tables.status_available') }}</option>
                                <option value="occupied">{{ t('tables.status_occupied') }}</option>
                                <option value="reserved">{{ t('tables.status_reserved') }}</option>
                                <option value="disabled">{{ t('tables.status_disabled') }}</option>
                            </select>
                        </div>
                    </div>

                    <label class="flex items-center gap-2 text-xs font-medium">
                        <input v-model="form.is_active" type="checkbox" />
                        {{ t('tables.active') }}
                    </label>
                </div>

                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="rounded-xl border border-(--ros-border) px-4 py-2 text-xs font-semibold" @click="showModal = false">
                        {{ t('common.cancel') }}
                    </button>
                    <button type="submit" :disabled="submitting" class="rounded-xl bg-(--ros-primary) px-4 py-2 text-xs font-semibold text-white">
                        {{ t('tables.save_table') }}
                    </button>
                </div>
            </form>
        </div>

        <!-- DELETE MODAL -->
        <div v-if="deleteTarget" class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/60 p-4" role="dialog" aria-modal="true">
            <div class="w-full max-w-md rounded-2xl border border-(--ros-border) bg-white p-6 shadow-2xl dark:border-slate-800 dark:bg-slate-900">
                <h3 class="text-base font-bold">{{ t('rest.confirm_delete') }}</h3>
                <p class="mt-2 text-sm text-(--ros-text-secondary)">{{ t('tables.delete_confirm') }}</p>
                <div class="mt-5 flex justify-end gap-2">
                    <button type="button" class="rounded-xl border border-(--ros-border) px-4 py-2 text-xs font-semibold" @click="deleteTarget = null">
                        {{ t('common.cancel') }}
                    </button>
                    <button type="button" class="rounded-xl bg-red-600 px-4 py-2 text-xs font-semibold text-white" @click="confirmDelete">
                        {{ t('common.delete') }}
                    </button>
                </div>
            </div>
        </div>
    </RestaurantLayout>
</template>
