import { describe, it, expect, beforeEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { i18n, applyDocumentLocale } from '@/i18n';
import InvoicePreview from '@/components/invoices/InvoicePreview.vue';
import type { CustomerInvoiceRecord } from '@/services/invoiceService';

const sampleInvoice: CustomerInvoiceRecord = {
    id: 1,
    uuid: 'inv-ar-1',
    order_id: 22,
    invoice_number: 'INV-2026-000042',
    invoice_type: 'commercial_invoice',
    document_status: 'issued',
    issued_at: '2026-12-18T14:00:00Z',
    currency_code: 'DZD',
    currency_minor_unit: 2,
    locale: 'ar',
    subtotal_minor: 200000,
    discount_minor: 0,
    tax_minor: 38000,
    service_charge_minor: 0,
    total_minor: 238000,
    paid_minor: 238000,
    remaining_minor: 0,
    credited_minor: 0,
    payment_method: 'cash',
    payment_status: 'paid',
    format_template: 'a4',
    pdf_hash_sha256: null,
    is_immutable: true,
    restaurant_snapshot: { legal_name: 'دار الياسمين' },
    customer_snapshot: { name: 'يوسف بن علي', order_number: 'ORD-22' },
    legal_snapshot: {
        commercial_register_number: '16/00-123456B20',
        tax_id_number: '002016123456789',
        statistical_id_nis: '001122334455',
    },
    tax_breakdown: {},
    items: [
        {
            id: 101,
            invoice_id: 1,
            order_item_id: 50,
            product_name: { en: 'Grilled Lamb', fr: 'Agneau Grille', ar: 'لحم مشوي' },
            variation_name: null,
            quantity: 2,
            credited_quantity: 0,
            unit_price_minor: 100000,
            unit_extras_minor: 0,
            tax_rate_bps: 1900,
            tax_minor: 38000,
            line_total_minor: 200000,
            credited_minor: 0,
        },
    ],
};

describe('InvoicePreview', () => {
    beforeEach(() => {
        i18n.global.locale.value = 'ar';
        applyDocumentLocale('ar');
    });

    it('renders Arabic RTL layout with legal identifiers and thermal width switching', () => {
        const wrapper = mount(InvoicePreview, {
            props: { invoice: sampleInvoice, format: 'thermal_58mm' },
            global: { plugins: [i18n] },
        });

        expect(wrapper.attributes('dir')).toBe('rtl');
        expect(wrapper.classes()).toContain('max-w-[240px]');
        expect(wrapper.text()).toContain('INV-2026-000042');
        expect(wrapper.text()).toContain('لحم مشوي');
        expect(wrapper.text()).toContain('001122334455');
    });
});
