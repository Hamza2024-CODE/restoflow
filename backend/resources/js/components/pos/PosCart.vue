<script setup lang="ts">
import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import {
    CreditCard,
    PauseCircle,
    Percent,
    Send,
    ShoppingBag,
    Trash2,
    UserRound,
    UtensilsCrossed,
} from 'lucide-vue-next';
import PosCartItem from '@/components/pos/PosCartItem.vue';
import {
    formatPosMinor,
    type PosCartItemDraft,
    type PosOrderType,
    type PosPreviewResponse,
} from '@/services/posService';
import type { LocaleCode } from '@/types';

const props = defineProps<{
    items: PosCartItemDraft[];
    orderType: PosOrderType;
    tableId: number | null;
    allowOccupiedTable: boolean;
    tables: any[];
    customers: any[];
    selectedCustomerId: number | null;
    customerName: string;
    customerPhone: string;
    couponCode: string;
    customDiscountType: '' | 'percentage_bps' | 'fixed_minor';
    customDiscountValue: number;
    preview: PosPreviewResponse | null;
    currencyCode: string;
    currencyMinorUnit: number;
    canApplyDiscount: boolean;
    canOverrideDiscount: boolean;
    allowDeferDineIn: boolean;
    heldCartsCount: number;
    darkMode: boolean;
    submitting: boolean;
}>();

const emit = defineEmits<{
    (e: 'update:orderType', val: PosOrderType): void;
    (e: 'update:tableId', val: number | null): void;
    (e: 'update:allowOccupiedTable', val: boolean): void;
    (e: 'update:selectedCustomerId', val: number | null): void;
    (e: 'update:customerName', val: string): void;
    (e: 'update:customerPhone', val: string): void;
    (e: 'update:couponCode', val: string): void;
    (e: 'update:customDiscountType', val: '' | 'percentage_bps' | 'fixed_minor'): void;
    (e: 'update:customDiscountValue', val: number): void;
    (e: 'increment-item', key: string): void;
    (e: 'decrement-item', key: string): void;
    (e: 'remove-item', key: string): void;
    (e: 'update-item-notes', key: string, notes: string): void;
    (e: 'clear-cart'): void;
    (e: 'hold-cart'): void;
    (e: 'open-held-carts'): void;
    (e: 'open-checkout'): void;
    (e: 'send-unpaid-tab'): void;
}>();

const { t, locale } = useI18n();
const confirmClear = ref(false);

const selectedTable = computed(() => props.tables.find((tb) => tb.id === props.tableId) || null);
const totalItemsCount = computed(() => props.items.reduce((sum, it) => sum + it.quantity, 0));

function tableLabel(tb: any): string {
    const loc = locale.value as LocaleCode;
    const nm = tb.name?.[loc] || tb.name?.en || tb.code;
    return `${tb.code} — ${nm}`;
}

function handleClearClick(): void {
    if (!confirmClear.value) {
        confirmClear.value = true;
        return;
    }
    confirmClear.value = false;
    emit('clear-cart');
}
</script>

<template>
    <aside
        class="flex flex-col rounded-3xl border p-5 shadow-xl lg:sticky lg:top-4"
        :class="darkMode ? 'border-white/10 bg-slate-900/95 text-slate-100 shadow-slate-950/50' : 'border-(--ros-border) bg-white text-slate-900 shadow-slate-200/70'"
    >
        <!-- Header & Hold/Clear Controls -->
        <div class="flex flex-wrap items-center justify-between gap-2 border-b pb-3.5" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
            <div class="flex items-center gap-2">
                <h2 class="text-base font-extrabold">{{ t('pos.cart_title') }}</h2>
                <span v-if="totalItemsCount > 0" class="rounded-full bg-(--ros-primary)/15 px-2 py-0.5 text-[11px] font-extrabold tabular-nums text-(--ros-primary)">
                    {{ t('pos.items_in_cart', { count: totalItemsCount }) }}
                </span>
            </div>

            <div class="flex items-center gap-1.5">
                <button
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-xs font-semibold"
                    :class="darkMode ? 'border-slate-700 bg-slate-800 text-slate-200' : 'border-slate-200 bg-slate-50 text-slate-700'"
                    @click="emit('open-held-carts')"
                >
                    <PauseCircle class="h-3.5 w-3.5 text-(--ros-primary)" />
                    <span>{{ heldCartsCount }}</span>
                </button>

                <button
                    v-if="items.length"
                    type="button"
                    class="rounded-lg border px-2.5 py-1.5 text-xs font-semibold"
                    :class="darkMode ? 'border-slate-700 bg-slate-800 text-slate-200' : 'border-slate-200 bg-slate-50 text-slate-700'"
                    @click="emit('hold-cart')"
                >
                    {{ t('pos.hold_cart') }}
                </button>

                <button
                    v-if="items.length"
                    type="button"
                    class="inline-flex items-center gap-1 rounded-lg border px-2.5 py-1.5 text-xs font-semibold"
                    :class="confirmClear ? 'border-red-600 bg-red-600 text-white' : 'border-red-500/40 text-red-500'"
                    @click="handleClearClick"
                >
                    <Trash2 class="h-3.5 w-3.5" />
                    <span>{{ confirmClear ? t('rest.confirm_delete') : t('pos.clear_cart') }}</span>
                </button>
            </div>
        </div>

        <!-- Order Mode Toggle -->
        <div class="mt-3 grid grid-cols-2 gap-2">
            <button
                type="button"
                class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl border text-xs font-bold transition"
                :class="
                    orderType === 'dine_in'
                        ? 'border-(--ros-primary) bg-(--ros-primary) text-white'
                        : darkMode
                          ? 'border-slate-800 bg-slate-950 text-slate-300'
                          : 'border-slate-200 bg-slate-50 text-slate-700'
                "
                @click="emit('update:orderType', 'dine_in')"
            >
                <UtensilsCrossed class="h-4 w-4" />
                <span>{{ t('orders.type_dine_in') }}</span>
            </button>

            <button
                type="button"
                class="inline-flex min-h-11 items-center justify-center gap-1.5 rounded-xl border text-xs font-bold transition"
                :class="
                    orderType === 'takeaway'
                        ? 'border-(--ros-primary) bg-(--ros-primary) text-white'
                        : darkMode
                          ? 'border-slate-800 bg-slate-950 text-slate-300'
                          : 'border-slate-200 bg-slate-50 text-slate-700'
                "
                @click="emit('update:orderType', 'takeaway')"
            >
                <ShoppingBag class="h-4 w-4" />
                <span>{{ t('orders.type_takeaway') }}</span>
            </button>
        </div>

        <!-- Table Selection (Dine-in Visual Grid + Accessible Select) -->
        <div v-if="orderType === 'dine_in'" class="mt-3 space-y-2">
            <div v-if="tables.length" class="grid grid-cols-2 gap-1.5 sm:grid-cols-3">
                <button
                    v-for="tb in tables"
                    :key="tb.id"
                    type="button"
                    :disabled="tb.status === 'disabled' || tb.status === 'reserved'"
                    class="flex flex-col items-start rounded-xl border px-2.5 py-2 text-start text-[11px] transition disabled:cursor-not-allowed disabled:opacity-45"
                    :class="
                        tableId === tb.id
                            ? 'border-(--ros-primary) bg-(--ros-primary)/15 font-bold text-(--ros-primary)'
                            : darkMode
                              ? 'border-slate-800 bg-slate-950 text-slate-200 hover:border-slate-600'
                              : 'border-slate-200 bg-slate-50 text-slate-800 hover:border-slate-300'
                    "
                    @click="emit('update:tableId', tb.id)"
                >
                    <span class="flex w-full items-center justify-between gap-1 font-mono font-extrabold">
                        <span>{{ tb.code }}</span>
                        <span
                            class="h-2 w-2 rounded-full"
                            :class="tb.status === 'available' ? 'bg-emerald-500' : tb.status === 'occupied' ? 'bg-amber-500' : 'bg-slate-400'"
                        />
                    </span>
                    <span class="truncate text-[10px] opacity-75">{{ t('pos.guests_cap', { count: tb.capacity || 4 }) }}</span>
                </button>
            </div>

            <select
                :value="tableId ?? ''"
                :aria-label="t('pos.select_table')"
                class="w-full rounded-xl border px-3 py-2 text-xs font-semibold outline-none"
                :class="darkMode ? 'border-slate-700 bg-slate-950 text-white' : 'border-(--ros-border) bg-slate-50 text-slate-900'"
                @change="emit('update:tableId', ($event.target as HTMLSelectElement).value ? Number(($event.target as HTMLSelectElement).value) : null)"
            >
                <option value="">{{ t('pos.select_table') }}</option>
                <option
                    v-for="tb in tables"
                    :key="tb.id"
                    :value="tb.id"
                    :disabled="tb.status === 'disabled' || tb.status === 'reserved'"
                >
                    {{ tableLabel(tb) }}
                    <template v-if="tb.status === 'occupied'"> ({{ t('pos.table_occupied') }})</template>
                    <template v-else-if="tb.status === 'reserved'"> ({{ t('pos.table_reserved') }})</template>
                </option>
            </select>

            <label
                v-if="selectedTable && selectedTable.status === 'occupied'"
                class="flex items-center gap-2 rounded-lg border border-amber-500/40 bg-amber-500/10 px-3 py-1.5 text-xs font-semibold text-amber-600 dark:text-amber-300"
            >
                <input
                    type="checkbox"
                    :checked="allowOccupiedTable"
                    @change="emit('update:allowOccupiedTable', ($event.target as HTMLInputElement).checked)"
                />
                <span>{{ t('pos.allow_occupied_table') }}</span>
            </label>
        </div>

        <!-- Customer Quick Input -->
        <div class="mt-3 space-y-2">
            <div class="flex items-center gap-2">
                <UserRound class="h-4 w-4 shrink-0 opacity-60" />
                <select
                    :value="selectedCustomerId ?? ''"
                    class="w-full rounded-xl border px-3 py-2 text-xs outline-none"
                    :class="darkMode ? 'border-slate-700 bg-slate-950 text-white' : 'border-(--ros-border) bg-slate-50 text-slate-900'"
                    @change="emit('update:selectedCustomerId', ($event.target as HTMLSelectElement).value ? Number(($event.target as HTMLSelectElement).value) : null)"
                >
                    <option value="">{{ t('pos.customer_guest') }}</option>
                    <option v-for="c in customers" :key="c.id" :value="c.id">
                        {{ c.name }} ({{ c.phone }})
                    </option>
                </select>
            </div>

            <div v-if="!selectedCustomerId" class="grid grid-cols-2 gap-2">
                <input
                    :value="customerName"
                    type="text"
                    :placeholder="t('pos.customer_name')"
                    class="rounded-xl border px-2.5 py-2 text-xs outline-none"
                    :class="darkMode ? 'border-slate-700 bg-slate-950 text-white' : 'border-(--ros-border) bg-slate-50 text-slate-900'"
                    @input="emit('update:customerName', ($event.target as HTMLInputElement).value)"
                />
                <input
                    :value="customerPhone"
                    type="text"
                    :placeholder="t('pos.customer_phone')"
                    class="rounded-xl border px-2.5 py-2 text-xs outline-none"
                    :class="darkMode ? 'border-slate-700 bg-slate-950 text-white' : 'border-(--ros-border) bg-slate-50 text-slate-900'"
                    @input="emit('update:customerPhone', ($event.target as HTMLInputElement).value)"
                />
            </div>
        </div>

        <!-- Line Items -->
        <div class="mt-3 max-h-72 flex-1 space-y-2 overflow-y-auto pe-1">
            <div
                v-if="!items.length"
                class="flex h-36 flex-col items-center justify-center rounded-xl border border-dashed text-center text-xs opacity-65"
                :class="darkMode ? 'border-slate-800 text-slate-400' : 'border-slate-200 text-slate-500'"
            >
                <p>{{ t('pos.cart_empty') }}</p>
            </div>

            <PosCartItem
                v-for="it in items"
                :key="it.key"
                :item="it"
                :currency-code="currencyCode"
                :currency-minor-unit="currencyMinorUnit"
                :dark-mode="darkMode"
                @increment="emit('increment-item', $event)"
                @decrement="emit('decrement-item', $event)"
                @remove="emit('remove-item', $event)"
                @update:notes="(k, n) => emit('update-item-notes', k, n)"
            />
        </div>

        <!-- Discounts & Coupon -->
        <div v-if="canApplyDiscount || canOverrideDiscount" class="mt-3 space-y-2 border-t pt-3" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
            <div class="flex items-center gap-1.5 text-xs font-bold opacity-80">
                <Percent class="h-3.5 w-3.5 text-(--ros-primary)" />
                <span>{{ t('pos.discount_section') }}</span>
            </div>

            <div class="grid grid-cols-3 gap-1.5">
                <input
                    :value="couponCode"
                    type="text"
                    :placeholder="t('pos.coupon_code')"
                    class="rounded-xl border px-2.5 py-2 text-xs font-semibold uppercase outline-none"
                    :class="darkMode ? 'border-slate-700 bg-slate-950 text-white' : 'border-(--ros-border) bg-slate-50 text-slate-900'"
                    @input="emit('update:couponCode', ($event.target as HTMLInputElement).value)"
                />
                <select
                    :value="customDiscountType"
                    class="rounded-xl border px-2 py-2 text-xs outline-none"
                    :class="darkMode ? 'border-slate-700 bg-slate-950 text-white' : 'border-(--ros-border) bg-slate-50 text-slate-900'"
                    @change="emit('update:customDiscountType', ($event.target as HTMLSelectElement).value as any)"
                >
                    <option value="">--</option>
                    <option value="percentage_bps">{{ t('pos.discount_custom_pct') }}</option>
                    <option value="fixed_minor">{{ t('pos.discount_custom_fixed') }}</option>
                </select>
                <input
                    :value="customDiscountValue"
                    type="number"
                    min="0"
                    :disabled="!customDiscountType"
                    class="rounded-xl border px-2.5 py-2 text-xs font-mono outline-none"
                    :class="darkMode ? 'border-slate-700 bg-slate-950 text-white' : 'border-(--ros-border) bg-slate-50 text-slate-900'"
                    @input="emit('update:customDiscountValue', Number(($event.target as HTMLInputElement).value || 0))"
                />
            </div>
        </div>

        <!-- Financial Breakdown -->
        <div class="mt-3 space-y-1.5 border-t pt-3 text-xs" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
            <div class="flex justify-between">
                <span class="opacity-75">{{ t('pos.subtotal') }}</span>
                <span class="font-mono font-semibold">{{ formatPosMinor(preview?.subtotal_minor ?? 0, currencyCode, currencyMinorUnit) }}</span>
            </div>
            <div v-if="(preview?.discount_minor ?? 0) > 0" class="flex justify-between text-emerald-500 font-semibold">
                <span>{{ t('pos.discount') }}</span>
                <span class="font-mono">- {{ formatPosMinor(preview?.discount_minor ?? 0, currencyCode, currencyMinorUnit) }}</span>
            </div>
            <div v-if="(preview?.tax_minor ?? 0) > 0" class="flex justify-between">
                <span class="opacity-75">{{ preview?.tax_inclusive ? t('pos.tax_incl') : t('pos.tax_excl') }}</span>
                <span class="font-mono font-semibold">{{ formatPosMinor(preview?.tax_minor ?? 0, currencyCode, currencyMinorUnit) }}</span>
            </div>
            <div v-if="(preview?.service_charge_minor ?? 0) > 0" class="flex justify-between">
                <span class="opacity-75">{{ t('pos.service_charge') }}</span>
                <span class="font-mono font-semibold">{{ formatPosMinor(preview?.service_charge_minor ?? 0, currencyCode, currencyMinorUnit) }}</span>
            </div>

            <div class="flex items-center justify-between border-t pt-2 text-base font-extrabold" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
                <span>{{ t('pos.total') }}</span>
                <span class="font-mono text-(--ros-primary)">
                    {{ formatPosMinor(preview?.total_minor ?? 0, currencyCode, currencyMinorUnit) }}
                </span>
            </div>
        </div>

        <!-- Primary Cashier Action Buttons -->
        <div class="mt-4 space-y-2">
            <button
                type="button"
                :disabled="!items.length || submitting"
                class="inline-flex min-h-12 w-full items-center justify-center gap-2 rounded-xl bg-emerald-600 px-4 text-sm font-extrabold text-white transition hover:bg-emerald-500 disabled:cursor-not-allowed disabled:opacity-50"
                @click="emit('open-checkout')"
            >
                <CreditCard class="h-4 w-4" />
                <span>{{ t('pos.pay_now') }}</span>
            </button>

            <button
                v-if="allowDeferDineIn && orderType === 'dine_in'"
                type="button"
                :disabled="!items.length || !tableId || submitting"
                class="inline-flex min-h-10 w-full items-center justify-center gap-2 rounded-xl border px-4 text-xs font-bold transition disabled:opacity-50"
                :class="darkMode ? 'border-slate-700 bg-slate-800 text-slate-200 hover:bg-slate-700' : 'border-(--ros-border) bg-slate-50 text-slate-800 hover:bg-slate-100'"
                @click="emit('send-unpaid-tab')"
            >
                <Send class="h-3.5 w-3.5" />
                <span>{{ t('pos.send_unpaid_tab') }}</span>
            </button>
        </div>
    </aside>
</template>
