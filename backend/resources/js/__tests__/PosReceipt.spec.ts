import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { i18n } from '@/i18n';
import PosReceiptPreview from '@/components/pos/PosReceiptPreview.vue';

describe('PosReceiptPreview component', () => {
    beforeEach(() => {
        i18n.global.locale.value = 'en';
    });

    it('renders complete itemized receipt, taxes, split payments, change due, and triggers browser print', async () => {
        const printSpy = vi.fn();
        window.print = printSpy;

        const wrapper = mount(PosReceiptPreview, {
            props: {
                receipt: {
                    receipt_type: 'pos_order_receipt',
                    restaurant: { name: 'Dar El Yasmine', address: '12 Didouche', city: 'Algiers', phone: '+213550', tax_id_number: 'NIF-9988' },
                    order_uuid: 'ord-1',
                    order_number: 'POS-261218-0009',
                    tracking_token: 'abc',
                    created_at: new Date().toISOString(),
                    cashier_name: 'Meriem Mansouri',
                    order_type: 'dine_in',
                    table_label: 'T-02 — Salon 2',
                    customer_name: 'Karim',
                    currency_code: 'DZD',
                    currency_minor_unit: 2,
                    subtotal_minor: 100000,
                    discount_minor: 10000,
                    tax_inclusive: false,
                    tax_rate_bps: 1900,
                    tax_minor: 17100,
                    service_charge_bps: 0,
                    service_charge_minor: 0,
                    total_minor: 107100,
                    paid_minor: 107100,
                    remaining_minor: 0,
                    change_due_minor: 2900,
                    refunded_minor: 0,
                    payment_status: 'paid',
                    items: [
                        {
                            id: 1,
                            name: { en: 'Grilled Mechoui' },
                            variation: { en: 'Full Plate' },
                            extras: [{ name: { en: 'Extra Jus' }, quantity: 1 }],
                            quantity: 1,
                            unit_price_minor: 100000,
                            extras_unit_minor: 0,
                            line_total_minor: 100000,
                            notes: null,
                        },
                    ],
                    payments: [
                        {
                            uuid: 'p-1',
                            method: 'cash',
                            provider: 'pos_cash',
                            status: 'paid',
                            amount_minor: 60000,
                            received_minor: 62900,
                            change_due_minor: 2900,
                            refunded_minor: 0,
                            external_reference: null,
                            paid_at: new Date().toISOString(),
                            is_manual_settlement: true,
                        },
                        {
                            uuid: 'p-2',
                            method: 'manual_card',
                            provider: 'pos_manual_card',
                            status: 'paid',
                            amount_minor: 47100,
                            received_minor: 47100,
                            change_due_minor: 0,
                            refunded_minor: 0,
                            external_reference: 'AUTH-12',
                            paid_at: new Date().toISOString(),
                            is_manual_settlement: true,
                        },
                    ],
                },
            },
            global: { plugins: [i18n] },
        });

        const html = wrapper.text();
        expect(html).toContain('Dar El Yasmine');
        expect(html).toContain('NIF: NIF-9988');
        expect(html).toContain('#POS-261218-0009');
        expect(html).toContain('Grilled Mechoui');
        expect(html).toContain('1071.00 DZD');
        expect(html).toContain('29.00 DZD');
        expect(html).toContain('CASH');
        expect(html).toContain('MANUAL_CARD');

        const printBtn = wrapper.findAll('button').find((b) => b.text().includes('Print Receipt'));
        await printBtn!.trigger('click');
        expect(printSpy).toHaveBeenCalledTimes(1);
    });
});
