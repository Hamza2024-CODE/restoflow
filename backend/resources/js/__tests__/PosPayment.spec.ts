import { describe, it, expect, beforeEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { i18n } from '@/i18n';
import PosSplitPayment from '@/components/pos/PosSplitPayment.vue';

describe('PosSplitPayment component', () => {
    beforeEach(() => {
        i18n.global.locale.value = 'en';
    });

    it('calculates remaining balance and cash change due and surfaces manual settlement disclosure for card tenders', async () => {
        const wrapper = mount(PosSplitPayment, {
            props: {
                modelValue: [
                    { method: 'cash', amount_minor: 50000, received_minor: 60000 },
                    { method: 'manual_card', amount_minor: 30000, external_reference: 'TPE-100' },
                ],
                totalDueMinor: 80000,
                currencyCode: 'DZD',
                currencyMinorUnit: 2,
                darkMode: false,
            },
            global: { plugins: [i18n] },
        });

        const html = wrapper.text();
        expect(html).toContain('800.00 DZD');
        expect(html).toContain('100.00 DZD'); // Change due = 600.00 - 500.00
        expect(html).toContain('0.00 DZD'); // Remaining due
        expect(html).toContain('Manual countertop settlement');

        // Add split line emits updated array
        const addBtn = wrapper.findAll('button').find((b) => b.text().includes('Add Tender Line'));
        await addBtn!.trigger('click');
        expect(wrapper.emitted('update:modelValue')?.[0]?.[0]).toHaveLength(3);
    });
});
