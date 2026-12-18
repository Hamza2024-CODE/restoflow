import { describe, it, expect, vi, beforeEach } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createRouter, createMemoryHistory } from 'vue-router';
import { i18n } from '@/i18n';
import CreditNoteView from '@/views/invoices/CreditNoteView.vue';
import * as invoiceService from '@/services/invoiceService';
import { useAuthStore } from '@/stores/auth';

describe('CreditNoteView', () => {
    beforeEach(() => {
        localStorage.clear();
        setActivePinia(createPinia());
        vi.restoreAllMocks();
    });

    it('submits partial credit note payload against original immutable invoice', async () => {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/restaurant/invoices/:id/credit-note', component: CreditNoteView },
                { path: '/restaurant/invoices/:id', component: { template: '<div />' } },
            ],
        });
        await router.push('/restaurant/invoices/inv-99/credit-note');
        await router.isReady();

        const auth = useAuthStore();
        auth.setTenantSession({
            token: 't1',
            user: { id: 1, uuid: 'u1', name: 'Owner', email: 'o@t.local' } as any,
            restaurant: { id: 1, uuid: 'r1', name: 'Dar', slug: 'dar' } as any,
            role: 'restaurant_owner',
            permissions: ['invoices.view', 'invoices.credit_notes.create', 'invoices.credit_notes.approve'],
            memberships: [],
        });
        vi.spyOn(auth, 'fetchTenantContext').mockResolvedValue(undefined as any);

        vi.spyOn(invoiceService, 'fetchInvoice').mockResolvedValue({
            id: 99,
            uuid: 'inv-99',
            order_id: 1,
            invoice_number: 'INV-2026-000099',
            invoice_type: 'commercial_invoice',
            document_status: 'issued',
            issued_at: '2026-12-18T10:00:00Z',
            currency_code: 'DZD',
            currency_minor_unit: 2,
            locale: 'en',
            subtotal_minor: 100000,
            discount_minor: 0,
            tax_minor: 19000,
            service_charge_minor: 0,
            total_minor: 119000,
            paid_minor: 119000,
            remaining_minor: 0,
            credited_minor: 0,
            payment_method: 'cash',
            payment_status: 'paid',
            format_template: 'a4',
            pdf_hash_sha256: null,
            is_immutable: true,
            restaurant_snapshot: {},
            customer_snapshot: {},
            legal_snapshot: {},
            tax_breakdown: {},
            items: [],
        });

        const createSpy = vi.spyOn(invoiceService, 'createCreditNote').mockResolvedValue({
            id: 1,
            uuid: 'cn-1',
            invoice_id: 99,
            credit_note_number: 'CN-2026-000001',
            original_invoice_number: 'INV-2026-000099',
            credit_type: 'partial',
            status: 'issued',
            currency_code: 'DZD',
            currency_minor_unit: 2,
            locale: 'en',
            subtotal_reversed_minor: 10000,
            tax_reversed_minor: 1900,
            service_reversed_minor: 0,
            total_credited_minor: 11900,
            reason: 'Billing correction',
            issued_at: '2026-12-18T12:00:00Z',
        });

        const wrapper = mount(CreditNoteView, { global: { plugins: [router, i18n] } });
        await flushPromises();

        await wrapper.find('input[type="number"]').setValue(11900);
        await wrapper.find('textarea').setValue('Billing correction');
        await wrapper.find('form').trigger('submit.prevent');
        await flushPromises();

        expect(createSpy).toHaveBeenCalledWith('inv-99', expect.objectContaining({
            credit_type: 'partial',
            amount_minor: 11900,
            reason: 'Billing correction',
        }));
    });
});
