import { describe, it, expect, vi } from 'vitest';
import { mount } from '@vue/test-utils';
import { i18n } from '@/i18n';
import InvoiceFormatSelector from '@/components/invoices/InvoiceFormatSelector.vue';
import InvoicePrintLayout from '@/components/invoices/InvoicePrintLayout.vue';
import type { CustomerInvoiceRecord } from '@/services/invoiceService';

const inv: CustomerInvoiceRecord = {
    id: 2,
    uuid: 'inv-print-1',
    order_id: 2,
    invoice_number: 'INV-2026-000002',
    invoice_type: 'simplified_receipt',
    document_status: 'issued',
    issued_at: '2026-12-18T12:00:00Z',
    currency_code: 'DZD',
    currency_minor_unit: 2,
    locale: 'en',
    subtotal_minor: 50000,
    discount_minor: 0,
    tax_minor: 9500,
    service_charge_minor: 0,
    total_minor: 59500,
    paid_minor: 59500,
    remaining_minor: 0,
    credited_minor: 0,
    payment_method: 'cash',
    payment_status: 'paid',
    format_template: 'thermal_80mm',
    pdf_hash_sha256: null,
    is_immutable: true,
    restaurant_snapshot: { name: 'Cafe Atlas' },
    customer_snapshot: { name: 'Walk-in Guest', order_number: 'ORD-2' },
    legal_snapshot: {},
    tax_breakdown: {},
    items: [],
};

describe('InvoiceFormatSelector & InvoicePrintLayout', () => {
    it('emits selected thermal format and triggers browser print without claiming ESC/POS hardware driver', async () => {
        const selector = mount(InvoiceFormatSelector, {
            props: { modelValue: 'a4' },
            global: { plugins: [i18n] },
        });
        await selector.findAll('button')[1].trigger('click');
        expect(selector.emitted('update:modelValue')?.[0]).toEqual(['thermal_80mm']);

        const printSpy = vi.spyOn(window, 'print').mockImplementation(() => {});
        const layout = mount(InvoicePrintLayout, {
            props: { invoice: inv, format: 'thermal_80mm' },
            global: { plugins: [i18n] },
        });

        expect(layout.text()).toContain('ESC/POS');
        await layout.find('button').trigger('click');
        expect(printSpy).toHaveBeenCalledTimes(1);
    });
});
