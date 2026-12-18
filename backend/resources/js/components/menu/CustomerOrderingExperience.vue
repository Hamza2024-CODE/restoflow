<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { useI18n } from 'vue-i18n';
import {
    Armchair,
    Banknote,
    CheckCircle2,
    Minus,
    Plus,
    ShoppingCart,
    Tag,
    Trash2,
    X,
} from 'lucide-vue-next';
import MenuRenderer from '@/components/menu/MenuRenderer.vue';
import { api } from '@/services/api';
import type {
    CartSelectionPayload,
    LocaleCode,
    LocalizedText,
    OrderingCapabilities,
    PublicMenuPayload,
    PublicQrPayload,
} from '@/types';

interface CartRow extends CartSelectionPayload {
    key: string;
}

const props = withDefaults(
    defineProps<{
        payload: PublicMenuPayload | PublicQrPayload;
        qrToken?: string;
    }>(),
    {
        qrToken: undefined,
    }
);

const emit = defineEmits<{
    (e: 'switch-menu', slug: string): void;
}>();

const { t, locale } = useI18n();
const router = useRouter();

const cart = ref<CartRow[]>([]);
const drawerOpen = ref(false);
const toastMessage = ref<string | null>(null);
const previewTotals = ref<{
    subtotal_minor: number;
    discount_minor: number;
    tax_minor: number;
    tax_inclusive: boolean;
    service_charge_minor: number;
    total_minor: number;
    estimated_prep_minutes: number;
} | null>(null);
const previewError = ref<string | null>(null);
const submitError = ref<string | null>(null);
const submitting = ref(false);
const checkoutAttemptKey = ref(generateKey());

const qrContext = computed(() => ('qr' in props.payload ? props.payload.qr : null));
const ordering = computed<OrderingCapabilities>(() => ({
    allow_dine_in: true,
    allow_takeaway: true,
    allow_pickup: true,
    require_customer_phone: true,
    cash_payment_enabled: true,
    online_payment_enabled: false,
    tax_rate_bps: 0,
    tax_inclusive: false,
    service_charge_bps: 0,
    ...(props.payload.ordering || {}),
}));

const availableOrderTypes = computed<Array<'dine_in' | 'takeaway' | 'pickup'>>(() => {
    const types: Array<'dine_in' | 'takeaway' | 'pickup'> = [];
    if (qrContext.value?.qr_type === 'table' && qrContext.value.table && ordering.value.allow_dine_in) {
        types.push('dine_in');
        return types;
    }
    if (ordering.value.allow_takeaway) types.push('takeaway');
    if (ordering.value.allow_pickup) types.push('pickup');
    return types;
});

const canOrder = computed(() => availableOrderTypes.value.length > 0 && ordering.value.cash_payment_enabled);

const checkoutForm = reactive({
    order_type: (availableOrderTypes.value[0] || 'takeaway') as 'dine_in' | 'takeaway' | 'pickup',
    customer_name: '',
    customer_phone: '',
    customer_notes: '',
    coupon_code: '',
});

watch(
    availableOrderTypes,
    (next) => {
        if (next.length > 0 && !next.includes(checkoutForm.order_type)) {
            checkoutForm.order_type = next[0];
        }
    },
    { immediate: true }
);

function generateKey(): string {
    if (typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }
    return `ros-${Date.now()}-${Math.random().toString(36).slice(2, 10)}`;
}

function pickLocalized(map: LocalizedText | null | undefined, fallback = ''): string {
    if (!map) return fallback;
    const loc = locale.value as LocaleCode;
    return map[loc] || map.en || map.fr || map.ar || fallback;
}

function formatPrice(minor: number): string {
    const unit = props.payload.restaurant.currency_minor_unit ?? 2;
    const divisor = Math.pow(10, unit);
    const major = minor / divisor;
    const localeTag = locale.value === 'ar' ? 'ar-DZ' : locale.value === 'fr' ? 'fr-FR' : 'en-US';
    try {
        return new Intl.NumberFormat(localeTag, {
            style: 'currency',
            currency: props.payload.restaurant.currency_code || 'DZD',
            minimumFractionDigits: unit,
            maximumFractionDigits: unit,
        }).format(major);
    } catch {
        return `${major.toFixed(unit)} ${props.payload.restaurant.currency_code || 'DZD'}`;
    }
}

const totalItemCount = computed(() => cart.value.reduce((acc, row) => acc + row.quantity, 0));
const localSubtotalMinor = computed(() =>
    cart.value.reduce((acc, row) => acc + (row.unitPriceMinor + row.extrasUnitMinor) * row.quantity, 0)
);

function buildCartApiPayload() {
    return {
        qr_token: props.qrToken || undefined,
        restaurant_slug: props.qrToken ? undefined : props.payload.restaurant.slug,
        menu_slug: props.payload.menu.slug,
        order_type: checkoutForm.order_type,
        coupon_code: checkoutForm.coupon_code.trim() || undefined,
        customer_name: checkoutForm.customer_name.trim() || undefined,
        customer_phone: checkoutForm.customer_phone.trim() || undefined,
        customer_notes: checkoutForm.customer_notes.trim() || undefined,
        locale: locale.value,
        items: cart.value.map((row) => ({
            product_uuid: row.product.uuid,
            variation_id: row.variation?.id ?? undefined,
            quantity: row.quantity,
            notes: row.notes || undefined,
            extras: row.extras.map((e) => ({
                extra_id: e.extra.id,
                quantity: e.quantity,
            })),
        })),
    };
}

function addToCart(selection: CartSelectionPayload): void {
    const extraSig = selection.extras
        .map((e) => `${e.extra.id}:${e.quantity}`)
        .sort()
        .join(',');
    const sig = `${selection.product.uuid}|${selection.variation?.id ?? 0}|${extraSig}|${selection.notes}`;

    const existing = cart.value.find((r) => r.key === sig);
    if (existing) {
        existing.quantity = Math.min(50, existing.quantity + selection.quantity);
    } else {
        cart.value.push({ ...selection, key: sig });
    }
    checkoutAttemptKey.value = generateKey();
    toastMessage.value = `${pickLocalized(selection.product.name)} — ${t('ordering.item_added')}`;
    setTimeout(() => {
        toastMessage.value = null;
    }, 2400);
}

function updateRowQty(idx: number, delta: number): void {
    const row = cart.value[idx];
    if (!row) return;
    const next = row.quantity + delta;
    if (next <= 0) {
        cart.value.splice(idx, 1);
    } else {
        row.quantity = Math.min(50, next);
    }
    checkoutAttemptKey.value = generateKey();
}

async function refreshAuthoritativeTotals(): Promise<void> {
    if (cart.value.length === 0) {
        previewTotals.value = null;
        return;
    }
    previewError.value = null;
    try {
        const res = await api.post('/public/orders/preview-totals', buildCartApiPayload());
        previewTotals.value = res.data.data;
    } catch (e: any) {
        previewError.value = e?.response?.data?.message || null;
    }
}

watch(
    () => [drawerOpen.value, cart.value.length, checkoutForm.order_type],
    ([open]) => {
        if (open && cart.value.length > 0) {
            refreshAuthoritativeTotals();
        }
    }
);

async function submitOrder(): Promise<void> {
    if (submitting.value || cart.value.length === 0) return;
    submitting.value = true;
    submitError.value = null;
    try {
        const payload = {
            ...buildCartApiPayload(),
            payment_method: 'cash',
            idempotency_key: checkoutAttemptKey.value,
        };
        const res = await api.post('/public/orders', payload, {
            headers: {
                'Idempotency-Key': checkoutAttemptKey.value,
            },
        });
        const created = res.data.data;
        cart.value = [];
        drawerOpen.value = false;
        await router.push({
            name: 'public.track',
            params: { trackingToken: created.tracking_token },
        });
    } catch (e: any) {
        submitError.value = e?.response?.data?.message || 'Unable to place order right now.';
    } finally {
        submitting.value = false;
    }
}
</script>

<template>
    <div class="relative pb-24">
        <!-- SEATED TABLE BANNER WHEN SCANNED FROM TABLE QR -->
        <div
            v-if="qrContext?.table"
            class="border-b border-emerald-500/20 bg-emerald-500/10 px-4 py-2 text-xs font-semibold text-emerald-800 sm:px-6"
        >
            <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-2">
                <span class="inline-flex items-center gap-2">
                    <Armchair class="h-4 w-4 text-emerald-700" />
                    {{ t('ordering.table_badge') }}: {{ qrContext.table.code }} — {{ pickLocalized(qrContext.table.name) }}
                    <span v-if="qrContext.table.zone" class="opacity-75">({{ qrContext.table.zone }})</span>
                </span>
            </div>
        </div>

        <!-- ADD-TO-CART TOAST -->
        <div
            v-if="toastMessage"
            class="fixed top-14 end-4 z-40 inline-flex items-center gap-2 rounded-xl bg-emerald-600 px-4 py-2.5 text-xs font-semibold text-white shadow-lg"
        >
            <CheckCircle2 class="h-4 w-4" />
            <span>{{ toastMessage }}</span>
        </div>

        <MenuRenderer
            :restaurant="payload.restaurant"
            :menu-name="payload.menu.name"
            :config="payload.menu.config"
            :categories="payload.categories"
            :locale="locale as LocaleCode"
            :available-menus="payload.available_menus"
            :active-menu-slug="payload.menu.slug"
            :orderable="canOrder"
            @switch-menu="emit('switch-menu', $event)"
            @add-to-cart="addToCart"
        />

        <!-- STICKY BOTTOM CART BAR -->
        <div
            v-if="canOrder && totalItemCount > 0"
            class="fixed inset-x-0 bottom-0 z-30 border-t border-(--ros-border) bg-white/95 px-4 py-3 shadow-lg backdrop-blur-sm"
        >
            <div class="mx-auto flex max-w-4xl items-center justify-between gap-4">
                <div class="flex items-center gap-3">
                    <span class="flex h-10 w-10 items-center justify-center rounded-xl bg-(--ros-primary) text-white font-bold text-sm">
                        {{ totalItemCount }}
                    </span>
                    <div>
                        <p class="text-xs font-semibold text-(--ros-text-secondary)">{{ t('ordering.cart_title') }}</p>
                        <p class="text-sm font-bold text-(--ros-text-primary)">{{ formatPrice(localSubtotalMinor) }}</p>
                    </div>
                </div>
                <button
                    type="button"
                    class="inline-flex items-center gap-2 rounded-xl bg-(--ros-primary) px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-(--ros-primary-hover)"
                    @click="drawerOpen = true"
                >
                    <ShoppingCart class="h-4 w-4" />
                    {{ t('ordering.view_cart') }}
                </button>
            </div>
        </div>

        <!-- CART & CHECKOUT MODAL / DRAWER -->
        <div
            v-if="drawerOpen"
            class="fixed inset-0 z-50 flex justify-end bg-slate-950/60 backdrop-blur-xs"
            role="dialog"
            aria-modal="true"
            @click.self="drawerOpen = false"
        >
            <form
                class="flex h-full w-full max-w-md flex-col bg-white shadow-2xl"
                @submit.prevent="submitOrder"
            >
                <div class="flex items-center justify-between border-b border-(--ros-border) px-5 py-4">
                    <h2 class="text-base font-bold text-(--ros-text-primary)">{{ t('ordering.cart_title') }}</h2>
                    <button type="button" class="rounded-lg p-1.5 text-(--ros-text-secondary) hover:bg-slate-100" @click="drawerOpen = false">
                        <X class="h-5 w-5" />
                    </button>
                </div>

                <div class="flex-1 space-y-5 overflow-y-auto p-5">
                    <p v-if="cart.length === 0" class="py-8 text-center text-sm text-(--ros-text-secondary)">
                        {{ t('ordering.cart_empty') }}
                    </p>

                    <div v-else class="space-y-3">
                        <div
                            v-for="(row, idx) in cart"
                            :key="row.key"
                            class="rounded-xl border border-(--ros-border) p-3"
                        >
                            <div class="flex items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <p class="text-sm font-bold text-(--ros-text-primary)">{{ pickLocalized(row.product.name) }}</p>
                                    <p v-if="row.variation" class="text-xs text-(--ros-text-secondary)">{{ pickLocalized(row.variation.name) }}</p>
                                    <p v-if="row.extras.length" class="mt-0.5 text-[11px] text-(--ros-text-secondary)">
                                        + {{ row.extras.map((e) => `${pickLocalized(e.extra.name)} x${e.quantity}`).join(', ') }}
                                    </p>
                                    <p v-if="row.notes" class="mt-0.5 text-[11px] italic text-(--ros-text-secondary)">"{{ row.notes }}"</p>
                                </div>
                                <span class="text-xs font-bold text-(--ros-primary)">
                                    {{ formatPrice((row.unitPriceMinor + row.extrasUnitMinor) * row.quantity) }}
                                </span>
                            </div>

                            <div class="mt-2.5 flex items-center justify-between">
                                <div class="inline-flex items-center gap-2">
                                    <button
                                        type="button"
                                        class="rounded-lg border border-(--ros-border) p-1"
                                        @click="updateRowQty(idx, -1)"
                                    >
                                        <Minus class="h-3.5 w-3.5" />
                                    </button>
                                    <span class="w-5 text-center text-xs font-bold">{{ row.quantity }}</span>
                                    <button
                                        type="button"
                                        class="rounded-lg border border-(--ros-border) p-1"
                                        @click="updateRowQty(idx, 1)"
                                    >
                                        <Plus class="h-3.5 w-3.5" />
                                    </button>
                                </div>
                                <button
                                    type="button"
                                    class="rounded-lg p-1 text-red-500 hover:bg-red-50"
                                    @click="cart.splice(idx, 1)"
                                >
                                    <Trash2 class="h-3.5 w-3.5" />
                                </button>
                            </div>
                        </div>

                        <!-- ORDER TYPE SELECTOR -->
                        <div class="space-y-1.5 pt-2">
                            <p class="text-xs font-semibold text-(--ros-text-secondary)">{{ t('ordering.order_type') }}</p>
                            <div class="grid grid-cols-2 gap-2">
                                <button
                                    v-for="mode in availableOrderTypes"
                                    :key="mode"
                                    type="button"
                                    class="rounded-xl border px-3 py-2 text-xs font-semibold transition"
                                    :class="
                                        checkoutForm.order_type === mode
                                            ? 'border-(--ros-primary) bg-blue-50 text-(--ros-primary)'
                                            : 'border-(--ros-border) text-(--ros-text-secondary)'
                                    "
                                    @click="checkoutForm.order_type = mode"
                                >
                                    {{ t(`orders.type_${mode}`) }}
                                </button>
                            </div>
                        </div>

                        <!-- GUEST INFO -->
                        <div class="space-y-3">
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('ordering.customer_name') }} *</label>
                                <input
                                    v-model="checkoutForm.customer_name"
                                    required
                                    minlength="2"
                                    type="text"
                                    class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm outline-none focus:border-(--ros-primary)"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">
                                    {{ t('ordering.customer_phone') }} <span v-if="ordering.require_customer_phone">*</span>
                                </label>
                                <input
                                    v-model="checkoutForm.customer_phone"
                                    :required="ordering.require_customer_phone"
                                    type="tel"
                                    class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm outline-none focus:border-(--ros-primary)"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('ordering.customer_notes') }}</label>
                                <textarea
                                    v-model="checkoutForm.customer_notes"
                                    rows="2"
                                    maxlength="500"
                                    class="w-full rounded-xl border border-(--ros-border) px-3 py-2 text-sm outline-none focus:border-(--ros-primary)"
                                />
                            </div>
                        </div>

                        <!-- COUPON CODE -->
                        <div>
                            <label class="mb-1 block text-xs font-semibold text-(--ros-text-secondary)">{{ t('ordering.coupon_code') }}</label>
                            <div class="flex gap-2">
                                <div class="relative flex-1">
                                    <Tag class="pointer-events-none absolute top-1/2 h-3.5 w-3.5 -translate-y-1/2 start-3 text-(--ros-text-secondary)" />
                                    <input
                                        v-model="checkoutForm.coupon_code"
                                        type="text"
                                        class="w-full rounded-xl border border-(--ros-border) py-2 ps-9 pe-3 text-xs uppercase outline-none focus:border-(--ros-primary)"
                                    />
                                </div>
                                <button
                                    type="button"
                                    class="rounded-xl border border-(--ros-border) px-3.5 py-2 text-xs font-semibold hover:bg-slate-50"
                                    @click="refreshAuthoritativeTotals"
                                >
                                    {{ t('ordering.apply_coupon') }}
                                </button>
                            </div>
                            <p v-if="previewError" class="mt-1 text-xs font-medium text-red-600">{{ previewError }}</p>
                        </div>

                        <!-- SERVER TOTALS SUMMARY -->
                        <div class="space-y-1.5 rounded-2xl border border-(--ros-border) bg-slate-50 p-4 text-xs">
                            <div class="flex justify-between">
                                <span class="text-(--ros-text-secondary)">{{ t('ordering.subtotal') }}</span>
                                <span class="font-semibold">{{ formatPrice(previewTotals?.subtotal_minor ?? localSubtotalMinor) }}</span>
                            </div>
                            <div v-if="(previewTotals?.discount_minor ?? 0) > 0" class="flex justify-between text-emerald-700">
                                <span>{{ t('ordering.discount') }}</span>
                                <span class="font-semibold">-{{ formatPrice(previewTotals!.discount_minor) }}</span>
                            </div>
                            <div v-if="(previewTotals?.tax_minor ?? 0) > 0" class="flex justify-between text-(--ros-text-secondary)">
                                <span>
                                    {{ t('ordering.tax') }}
                                    <span v-if="previewTotals?.tax_inclusive">({{ t('ordering.tax_included') }})</span>
                                </span>
                                <span>{{ formatPrice(previewTotals!.tax_minor) }}</span>
                            </div>
                            <div v-if="(previewTotals?.service_charge_minor ?? 0) > 0" class="flex justify-between text-(--ros-text-secondary)">
                                <span>{{ t('ordering.service_charge') }}</span>
                                <span>{{ formatPrice(previewTotals!.service_charge_minor) }}</span>
                            </div>
                            <div class="flex justify-between border-t border-(--ros-border) pt-2 text-sm font-bold text-(--ros-text-primary)">
                                <span>{{ t('ordering.total') }}</span>
                                <span class="text-(--ros-primary)">{{ formatPrice(previewTotals?.total_minor ?? localSubtotalMinor) }}</span>
                            </div>
                            <div class="flex items-center gap-1.5 pt-1 text-[11px] text-(--ros-text-secondary)">
                                <Banknote class="h-3.5 w-3.5 text-emerald-600" />
                                <span>{{ t('ordering.payment_cash') }}</span>
                            </div>
                        </div>

                        <div
                            v-if="submitError"
                            class="rounded-xl border border-red-500/30 bg-red-500/10 px-3 py-2 text-xs font-semibold text-red-700"
                        >
                            {{ submitError }}
                        </div>
                    </div>
                </div>

                <div class="border-t border-(--ros-border) p-4">
                    <button
                        type="submit"
                        :disabled="submitting || cart.length === 0"
                        class="w-full rounded-xl bg-(--ros-primary) py-3 text-sm font-semibold text-white transition hover:bg-(--ros-primary-hover) disabled:opacity-50"
                    >
                        {{ submitting ? t('ordering.placing') : t('ordering.place_order') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
