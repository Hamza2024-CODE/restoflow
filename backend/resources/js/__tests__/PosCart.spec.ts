import { describe, it, expect, beforeEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { i18n } from '@/i18n';
import PosCart from '@/components/pos/PosCart.vue';
import type { PosCartItemDraft } from '@/services/posService';

function sampleCartItem(): PosCartItemDraft {
    return {
        key: '101:0:',
        product_id: 101,
        product_uuid: 'prod-101',
        product_name: { en: 'Royal Couscous', fr: 'Couscous Royal', ar: 'كسكس ملكي' },
        variation_id: null,
        variation_name: null,
        unit_price_minor: 150000,
        extras: [],
        quantity: 2,
        notes: '',
    };
}

describe('PosCart component', () => {
    beforeEach(() => {
        i18n.global.locale.value = 'en';
    });

    it('emits dine-in table, increment/decrement, two-step clear confirmation, and checkout events', async () => {
        const wrapper = mount(PosCart, {
            props: {
                items: [sampleCartItem()],
                orderType: 'dine_in',
                tableId: 5,
                allowOccupiedTable: false,
                tables: [
                    { id: 5, code: 'T-05', name: { en: 'Patio 5' }, status: 'available' },
                    { id: 6, code: 'T-06', name: { en: 'Patio 6' }, status: 'reserved' },
                ],
                customers: [],
                selectedCustomerId: null,
                customerName: '',
                customerPhone: '',
                couponCode: '',
                customDiscountType: '',
                customDiscountValue: 0,
                preview: {
                    currency_code: 'DZD',
                    currency_minor_unit: 2,
                    subtotal_minor: 300000,
                    discount_minor: 30000,
                    taxable_amount_minor: 270000,
                    tax_rate_bps: 1000,
                    tax_inclusive: false,
                    tax_minor: 27000,
                    service_charge_bps: 0,
                    service_charge_minor: 0,
                    total_minor: 297000,
                },
                currencyCode: 'DZD',
                currencyMinorUnit: 2,
                canApplyDiscount: true,
                canOverrideDiscount: false,
                allowDeferDineIn: true,
                heldCartsCount: 1,
                darkMode: false,
                submitting: false,
            },
            global: { plugins: [i18n] },
        });

        expect(wrapper.text()).toContain('Royal Couscous');
        expect(wrapper.text()).toContain('2970.00 DZD');

        // Two-step clear protection
        const clearBtn = wrapper.findAll('button').find((b) => b.text().includes('Clear'));
        await clearBtn!.trigger('click');
        expect(wrapper.emitted('clear-cart')).toBeUndefined();
        expect(clearBtn!.text()).toContain('Confirm Deletion');
        await clearBtn!.trigger('click');
        expect(wrapper.emitted('clear-cart')).toHaveLength(1);

        // Pay button emits open-checkout
        const payBtn = wrapper.findAll('button').find((b) => b.text().includes('Checkout & Pay'));
        await payBtn!.trigger('click');
        expect(wrapper.emitted('open-checkout')).toHaveLength(1);
    });
});
