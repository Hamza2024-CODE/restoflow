<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import { useI18n } from 'vue-i18n';
import { AlertTriangle, X } from 'lucide-vue-next';
import {
    posService,
    type CashRegisterSessionRecord,
    type PosCartItemDraft,
    type PosCatalogProduct,
    type PosCatalogResponse,
    type PosOrderType,
    type PosPaymentInput,
    type PosPreviewResponse,
    type PosReceiptPayload,
} from '@/services/posService';
import { useAuthStore } from '@/stores/auth';
import PosNavBar from '@/components/pos/PosNavBar.vue';
import PosCategoryNavigation from '@/components/pos/PosCategoryNavigation.vue';
import PosProductGrid from '@/components/pos/PosProductGrid.vue';
import PosCart from '@/components/pos/PosCart.vue';
import PosCheckoutDialog from '@/components/pos/PosCheckoutDialog.vue';
import PosReceiptPreview from '@/components/pos/PosReceiptPreview.vue';

const DARK_KEY = 'ros_pos_dark_mode';

const { t, locale } = useI18n();
const auth = useAuthStore();

const darkMode = ref(localStorage.getItem(DARK_KEY) === 'true');
const loading = ref(true);
const errorMessage = ref('');
const catalog = ref<PosCatalogResponse | null>(null);
const tables = ref<any[]>([]);
const customers = ref<any[]>([]);
const heldCarts = ref<any[]>([]);
const activeSession = ref<CashRegisterSessionRecord | null>(null);

const search = ref('');
const selectedCategoryId = ref<number | null>(null);
const availableOnly = ref(true);

const cartItems = ref<PosCartItemDraft[]>([]);
const orderType = ref<PosOrderType>('takeaway');
const tableId = ref<number | null>(null);
const allowOccupiedTable = ref(false);
const selectedCustomerId = ref<number | null>(null);
const customerName = ref('');
const customerPhone = ref('');
const couponCode = ref('');
const customDiscountType = ref<'' | 'percentage_bps' | 'fixed_minor'>('');
const customDiscountValue = ref(0);

const preview = ref<PosPreviewResponse | null>(null);
const showCheckout = ref(false);
const showHeldModal = ref(false);
const submitting = ref(false);
const checkoutError = ref('');
const receipt = ref<PosReceiptPayload | null>(null);

const canApplyDiscount = computed(() => auth.tenantPermissions.includes('pos.discount.apply'));
const canOverrideDiscount = computed(() => auth.tenantPermissions.includes('pos.discount.override'));

const currencyCode = computed(() => catalog.value?.restaurant.currency_code || 'DZD');
const currencyMinorUnit = computed(() => catalog.value?.restaurant.currency_minor_unit ?? 2);

const filteredProducts = computed(() => {
    const list = catalog.value?.products || [];
    const term = search.value.trim().toLowerCase();

    return list.filter((p) => {
        if (selectedCategoryId.value !== null && p.category_id !== selectedCategoryId.value) return false;
        if (availableOnly.value && !p.is_available) return false;
        if (term) {
            const skuMatch = (p.sku || '').toLowerCase().includes(term);
            const names = [p.name?.en, p.name?.fr, p.name?.ar].filter(Boolean).join(' ').toLowerCase();
            if (!skuMatch && !names.includes(term)) return false;
        }
        return true;
    });
});

function toggleTheme(): void {
    darkMode.value = !darkMode.value;
    localStorage.setItem(DARK_KEY, darkMode.value ? 'true' : 'false');
}

function buildItemKey(productId: number, variationId: number | null, extraIds: number[]): string {
    return `${productId}:${variationId ?? 0}:${[...extraIds].sort((a, b) => a - b).join(',')}`;
}

function resolveUnitPrice(product: PosCatalogProduct, variationId: number | null): number {
    if (!variationId) return product.base_price_minor;
    const variation = product.variations?.find((v) => v.id === variationId);
    if (!variation) return product.base_price_minor;
    if (variation.pricing_mode === 'override' && variation.price_minor !== null) {
        return variation.price_minor;
    }
    return Math.max(0, product.base_price_minor + (variation.price_delta_minor ?? 0));
}

function handleAddProduct(payload: {
    product: PosCatalogProduct;
    variationId: number | null;
    extraSelections: Array<{ extra_id: number; quantity: number }>;
}): void {
    const extraIds = payload.extraSelections.map((e) => e.extra_id);
    const key = buildItemKey(payload.product.id, payload.variationId, extraIds);
    const existing = cartItems.value.find((it) => it.key === key);

    if (existing) {
        existing.quantity += 1;
        return;
    }

    const variation = payload.product.variations?.find((v) => v.id === payload.variationId);
    const resolvedExtras = payload.extraSelections
        .map((sel) => {
            const found = payload.product.extras?.find((ex) => ex.id === sel.extra_id);
            if (!found) return null;
            return { extra_id: found.id, name: found.name, price_minor: found.price_minor, quantity: sel.quantity };
        })
        .filter((x): x is NonNullable<typeof x> => Boolean(x));

    cartItems.value.push({
        key,
        product_id: payload.product.id,
        product_uuid: payload.product.uuid,
        product_name: payload.product.name,
        variation_id: payload.variationId,
        variation_name: variation?.name ?? null,
        unit_price_minor: resolveUnitPrice(payload.product, payload.variationId),
        extras: resolvedExtras,
        quantity: 1,
        notes: '',
    });
}

function incrementItem(key: string): void {
    const found = cartItems.value.find((it) => it.key === key);
    if (found) found.quantity += 1;
}

function decrementItem(key: string): void {
    const idx = cartItems.value.findIndex((it) => it.key === key);
    if (idx === -1) return;
    if (cartItems.value[idx].quantity <= 1) {
        cartItems.value.splice(idx, 1);
    } else {
        cartItems.value[idx].quantity -= 1;
    }
}

function removeItem(key: string): void {
    cartItems.value = cartItems.value.filter((it) => it.key !== key);
}

function updateItemNotes(key: string, notes: string): void {
    const found = cartItems.value.find((it) => it.key === key);
    if (found) found.notes = notes;
}

function resetCart(): void {
    cartItems.value = [];
    couponCode.value = '';
    customDiscountType.value = '';
    customDiscountValue.value = 0;
    preview.value = null;
}

async function refreshAuthoritativePreview(): Promise<void> {
    if (!cartItems.value.length) {
        preview.value = null;
        return;
    }

    try {
        preview.value = await posService.preview({
            currency_code: currencyCode.value,
            coupon_code: couponCode.value.trim() || undefined,
            custom_discount_type: customDiscountType.value || undefined,
            custom_discount_value: customDiscountType.value ? customDiscountValue.value : undefined,
            items: cartItems.value.map((it) => ({
                product_id: it.product_id,
                variation_id: it.variation_id,
                quantity: it.quantity,
                extras: it.extras.map((ex) => ({ extra_id: ex.extra_id, quantity: ex.quantity })),
            })),
        });
        errorMessage.value = '';
    } catch (err: any) {
        errorMessage.value = err?.response?.data?.message || 'Unable to compute POS totals.';
    }
}

watch(
    [cartItems, couponCode, customDiscountType, customDiscountValue],
    () => {
        void refreshAuthoritativePreview();
    },
    { deep: true }
);

function generateIdempotencyKey(): string {
    return typeof crypto !== 'undefined' && typeof crypto.randomUUID === 'function'
        ? crypto.randomUUID()
        : `pos-${Date.now()}-${Math.random().toString(16).slice(2)}`;
}

async function executeCheckout(payments: PosPaymentInput[], deferPayment = false): Promise<void> {
    submitting.value = true;
    checkoutError.value = '';
    errorMessage.value = '';

    try {
        const res = await posService.checkout(
            {
                order_type: orderType.value,
                table_id: orderType.value === 'dine_in' ? tableId.value : null,
                allow_occupied_table: allowOccupiedTable.value,
                customer_id: selectedCustomerId.value,
                customer_name: customerName.value.trim() || undefined,
                customer_phone: customerPhone.value.trim() || undefined,
                coupon_code: couponCode.value.trim() || undefined,
                custom_discount_type: customDiscountType.value || undefined,
                custom_discount_value: customDiscountType.value ? customDiscountValue.value : undefined,
                locale: locale.value,
                currency_code: currencyCode.value,
                register_session_uuid: activeSession.value?.uuid,
                defer_payment: deferPayment,
                items: cartItems.value.map((it) => ({
                    product_id: it.product_id,
                    variation_id: it.variation_id,
                    quantity: it.quantity,
                    notes: it.notes || undefined,
                    extras: it.extras.map((ex) => ({ extra_id: ex.extra_id, quantity: ex.quantity })),
                })),
                payments: deferPayment ? [] : payments,
            },
            generateIdempotencyKey()
        );

        showCheckout.value = false;
        receipt.value = res.receipt;
        resetCart();
        await reloadState();
    } catch (err: any) {
        const msg = err?.response?.data?.message || 'POS checkout failed.';
        checkoutError.value = msg;
        errorMessage.value = msg;
    } finally {
        submitting.value = false;
    }
}

async function handleHoldCurrentCart(): Promise<void> {
    if (!cartItems.value.length) return;
    try {
        await posService.holdCart({
            label: `${orderType.value.toUpperCase()} — ${cartItems.value.length} items`,
            order_type: orderType.value,
            table_id: orderType.value === 'dine_in' ? tableId.value : null,
            cart_payload: {
                items: cartItems.value,
                customerName: customerName.value,
                customerPhone: customerPhone.value,
            },
        });
        resetCart();
        heldCarts.value = await posService.listHeldCarts();
    } catch (err: any) {
        errorMessage.value = err?.response?.data?.message || 'Unable to hold cart.';
    }
}

async function resumeHeldCart(held: any): Promise<void> {
    orderType.value = held.order_type;
    tableId.value = held.table_id;
    cartItems.value = held.cart_payload?.items || [];
    customerName.value = held.cart_payload?.customerName || '';
    customerPhone.value = held.cart_payload?.customerPhone || '';
    showHeldModal.value = false;
    await posService.releaseHeldCart(held.uuid);
    heldCarts.value = await posService.listHeldCarts();
}

async function reloadState(): Promise<void> {
    loading.value = true;
    try {
        const [catRes, tablesRes, custRes, regsRes, heldRes] = await Promise.all([
            posService.getCatalog(),
            posService.getTables(),
            posService.getCustomers(),
            posService.listRegisters().catch(() => []),
            posService.listHeldCarts().catch(() => []),
        ]);
        catalog.value = catRes;
        tables.value = tablesRes;
        customers.value = custRes;
        heldCarts.value = heldRes;
        const openReg = regsRes.find((r) => r.open_session?.status === 'open');
        activeSession.value = openReg?.open_session || null;
    } catch (err: any) {
        errorMessage.value = err?.response?.data?.message || 'Failed to load POS workspace.';
    } finally {
        loading.value = false;
    }
}

onMounted(async () => {
    if (auth.isTenantAuthenticated && !auth.activeRestaurant) {
        try {
            await auth.fetchTenantContext();
        } catch {
            // handled by router/api interceptor
        }
    }
    await reloadState();
});
</script>

<template>
    <div class="min-h-screen transition-colors" :class="darkMode ? 'dark bg-[#0F172A] text-slate-100' : 'bg-[#F8FAFC] text-[#0F172A]'">
        <PosNavBar
            :dark-mode="darkMode"
            :active-session="activeSession"
            :currency-code="currencyCode"
            :currency-minor-unit="currencyMinorUnit"
            @toggle-theme="toggleTheme"
        />

        <main class="mx-auto max-w-[2000px] space-y-4 px-4 py-4 lg:px-6 print:hidden">
            <!-- Shift Requirement Banner -->
            <div
                v-if="catalog?.settings.pos_require_open_register && !activeSession"
                role="status"
                class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-500/45 bg-amber-500/15 px-4 py-3 text-xs font-semibold text-amber-700 dark:text-amber-300"
            >
                <div class="flex items-center gap-2">
                    <AlertTriangle class="h-4 w-4 shrink-0" />
                    <span>{{ t('pos.register_required_warning') }}</span>
                </div>
                <RouterLink
                    to="/restaurant/pos/registers"
                    class="rounded-lg bg-amber-500 px-3 py-1.5 text-xs font-bold text-slate-950"
                >
                    {{ t('pos.open_shift') }}
                </RouterLink>
            </div>

            <div
                v-if="errorMessage"
                role="alert"
                class="flex items-center justify-between gap-2 rounded-xl border border-red-500/45 bg-red-600/15 px-4 py-2.5 text-xs font-semibold text-red-500"
            >
                <span>{{ errorMessage }}</span>
                <button type="button" @click="errorMessage = ''">
                    <X class="h-4 w-4" />
                </button>
            </div>

            <div class="grid grid-cols-1 gap-4 lg:grid-cols-12">
                <!-- Left/Main Catalog Area -->
                <section class="space-y-4 lg:col-span-7 xl:col-span-8">
                    <PosCategoryNavigation
                        :categories="catalog?.categories || []"
                        :selected-category-id="selectedCategoryId"
                        :dark-mode="darkMode"
                        @select="selectedCategoryId = $event"
                    />

                    <div v-if="loading" class="grid grid-cols-2 gap-3 sm:grid-cols-3 xl:grid-cols-4">
                        <div
                            v-for="n in 8"
                            :key="n"
                            class="h-44 animate-pulse rounded-2xl border"
                            :class="darkMode ? 'border-slate-800 bg-slate-900' : 'border-slate-200 bg-white'"
                        />
                    </div>

                    <PosProductGrid
                        v-else
                        :products="filteredProducts"
                        :search="search"
                        :available-only="availableOnly"
                        :currency-code="currencyCode"
                        :currency-minor-unit="currencyMinorUnit"
                        :dark-mode="darkMode"
                        @update:search="search = $event"
                        @update:available-only="availableOnly = $event"
                        @add-product="handleAddProduct"
                    />
                </section>

                <!-- Right Cart & Totals Area -->
                <section class="lg:col-span-5 xl:col-span-4">
                    <PosCart
                        :items="cartItems"
                        :order-type="orderType"
                        :table-id="tableId"
                        :allow-occupied-table="allowOccupiedTable"
                        :tables="tables"
                        :customers="customers"
                        :selected-customer-id="selectedCustomerId"
                        :customer-name="customerName"
                        :customer-phone="customerPhone"
                        :coupon-code="couponCode"
                        :custom-discount-type="customDiscountType"
                        :custom-discount-value="customDiscountValue"
                        :preview="preview"
                        :currency-code="currencyCode"
                        :currency-minor-unit="currencyMinorUnit"
                        :can-apply-discount="canApplyDiscount"
                        :can-override-discount="canOverrideDiscount"
                        :allow-defer-dine-in="true"
                        :held-carts-count="heldCarts.length"
                        :dark-mode="darkMode"
                        :submitting="submitting"
                        @update:order-type="orderType = $event"
                        @update:table-id="tableId = $event"
                        @update:allow-occupied-table="allowOccupiedTable = $event"
                        @update:selected-customer-id="selectedCustomerId = $event"
                        @update:customer-name="customerName = $event"
                        @update:customer-phone="customerPhone = $event"
                        @update:coupon-code="couponCode = $event"
                        @update:custom-discount-type="customDiscountType = $event"
                        @update:custom-discount-value="customDiscountValue = $event"
                        @increment-item="incrementItem"
                        @decrement-item="decrementItem"
                        @remove-item="removeItem"
                        @update-item-notes="updateItemNotes"
                        @clear-cart="resetCart"
                        @hold-cart="handleHoldCurrentCart"
                        @open-held-carts="showHeldModal = true"
                        @open-checkout="showCheckout = true"
                        @send-unpaid-tab="executeCheckout([], true)"
                    />
                </section>
            </div>
        </main>

        <!-- Checkout & Split Payment Modal -->
        <PosCheckoutDialog
            :open="showCheckout"
            :total-due-minor="preview?.total_minor ?? 0"
            :allow-partial-payment="Boolean(catalog?.settings.pos_allow_partial_payment)"
            :currency-code="currencyCode"
            :currency-minor-unit="currencyMinorUnit"
            :dark-mode="darkMode"
            :submitting="submitting"
            :error-message="checkoutError"
            @close="showCheckout = false"
            @confirm="(pays) => executeCheckout(pays, false)"
        />

        <!-- Held Carts Dialog -->
        <div
            v-if="showHeldModal"
            class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/75 p-4"
            role="dialog"
            aria-modal="true"
        >
            <div
                class="w-full max-w-md rounded-2xl border p-5 shadow-2xl"
                :class="darkMode ? 'border-slate-800 bg-slate-900 text-white' : 'border-slate-200 bg-white text-slate-900'"
            >
                <div class="flex items-center justify-between border-b pb-3" :class="darkMode ? 'border-slate-800' : 'border-slate-200'">
                    <h3 class="text-base font-bold">{{ t('pos.resume_held') }}</h3>
                    <button type="button" @click="showHeldModal = false">
                        <X class="h-4 w-4" />
                    </button>
                </div>

                <div class="mt-3 space-y-2">
                    <p v-if="!heldCarts.length" class="py-6 text-center text-xs opacity-65">No held carts.</p>
                    <button
                        v-for="hc in heldCarts"
                        :key="hc.uuid"
                        type="button"
                        class="flex w-full items-center justify-between rounded-xl border p-3 text-start text-xs font-bold hover:border-(--ros-primary)"
                        :class="darkMode ? 'border-slate-800 bg-slate-950' : 'border-slate-200 bg-slate-50'"
                        @click="resumeHeldCart(hc)"
                    >
                        <span>{{ hc.label }}</span>
                        <span class="uppercase text-(--ros-primary)">{{ hc.order_type }}</span>
                    </button>
                </div>
            </div>
        </div>

        <!-- Receipt Preview & Print -->
        <PosReceiptPreview :receipt="receipt" :dark-mode="darkMode" @close="receipt = null" />
    </div>
</template>
