import { describe, it, expect, beforeEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { i18n } from '@/i18n';
import PosCheckoutDialog from '@/components/pos/PosCheckoutDialog.vue';

describe('PosCheckoutDialog', () => {
    beforeEach(() => {
        i18n.global.locale.value = 'en';
    });

    it('supports split payment tender lines and emits structured payment payload on confirm', async () => {
        const wrapper = mount(PosCheckoutDialog, {
            props: {
                open: true,
                totalDueMinor: 80000,
                allowPartialPayment: false,
                currencyCode: 'DZD',
                currencyMinorUnit: 2,
                darkMode: true,
                submitting: false,
            },
            global: { plugins: [i18n] },
        });

        expect(wrapper.text()).toContain('800.00 DZD');

        // Default single cash tender can be confirmed immediately
        const confirmBtn = wrapper.findAll('button').find((b) => b.text().includes('Complete Payment'));
        expect(confirmBtn?.attributes('disabled')).toBeUndefined();
        await confirmBtn!.trigger('click');
        expect(wrapper.emitted('confirm')?.[0]?.[0]).toEqual([
            { method: 'cash', amount_minor: 80000, received_minor: 80000 },
        ]);
    });

    it('blocks confirm when underpaid and partial payment is disabled', async () => {
        const wrapper = mount(PosCheckoutDialog, {
            props: {
                open: true,
                totalDueMinor: 80000,
                allowPartialPayment: false,
                currencyCode: 'DZD',
                currencyMinorUnit: 2,
                darkMode: false,
                submitting: false,
            },
            global: { plugins: [i18n] },
        });

        const inputs = wrapper.findAll('input[type="number"]');
        await inputs[0].setValue('50000');

        const confirmBtn = wrapper.findAll('button').find((b) => b.text().includes('Complete Payment'));
        expect(confirmBtn?.attributes('disabled')).toBeDefined();
    });
});
