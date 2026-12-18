import { describe, it, expect, beforeEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { i18n, applyDocumentLocale } from '@/i18n';
import KitchenBoard from '@/components/kitchen/KitchenBoard.vue';
import type { KitchenBoardPayload, KitchenOrderTicket } from '@/services/kitchenService';

function makeTicket(idx: number, column: KitchenOrderTicket['column'], priority: KitchenOrderTicket['priority'] = 'normal'): KitchenOrderTicket {
    return {
        uuid: `ticket-${column}-${idx}`,
        order_number: `KDS-${100 + idx}`,
        order_type: idx % 2 === 0 ? 'dine_in' : 'takeaway',
        status: column === 'new' ? 'pending' : column === 'confirmed' ? 'accepted' : column,
        column,
        priority,
        priority_score: priority === 'urgent' ? 400 : 120,
        priority_reason: priority === 'urgent' ? 'overdue_critical' : 'standard',
        table_label: idx % 2 === 0 ? `T-0${idx}` : null,
        table_zone: idx % 2 === 0 ? 'Patio' : null,
        customer_name: `Guest ${idx}`,
        customer_notes: idx === 1 ? 'No onions' : null,
        kitchen_notes: null,
        estimated_prep_minutes: 15,
        elapsed_waiting_seconds: 180,
        prep_elapsed_seconds: 60,
        delay_minutes: priority === 'urgent' ? 4 : 0,
        is_delayed: priority === 'urgent',
        created_at: new Date().toISOString(),
        kitchen_received_at: new Date().toISOString(),
        accepted_at: null,
        preparing_at: column === 'preparing' || column === 'ready' ? new Date().toISOString() : null,
        ready_at: column === 'ready' ? new Date().toISOString() : null,
        kds_updated_at: new Date().toISOString(),
        items_progress: { total: 1, completed: column === 'ready' ? 1 : 0, preparing: column === 'preparing' ? 1 : 0, all_completed: column === 'ready' },
        items: [
            {
                id: idx * 10 + 1,
                product_name: { en: `Burger ${idx}`, fr: `Burger FR ${idx}`, ar: `برغر ${idx}` },
                variation_name: { en: 'Double', fr: 'Double', ar: 'مزدوج' },
                quantity: 2,
                extras: [{ name: { en: 'Cheddar', fr: 'Cheddar', ar: 'شيدر' }, quantity: 1 }],
                notes: null,
                kitchen_status: column === 'ready' ? 'completed' : column === 'preparing' ? 'preparing' : 'pending',
                requires_kitchen: true,
                station: { uuid: 'st-1', code: 'GRILL', name: { en: 'Grill', fr: 'Grill', ar: 'المشويات' }, color: '#EF4444', icon: 'Flame' },
                started_at: null,
                completed_at: null,
                prep_duration_seconds: null,
            },
        ],
    };
}

describe('KitchenBoard component', () => {
    beforeEach(() => {
        i18n.global.locale.value = 'en';
        applyDocumentLocale('en');
    });

    it('renders 4 columns with priority labels, localized item names, and empty states', () => {
        const columns: KitchenBoardPayload['columns'] = {
            new: [makeTicket(1, 'new', 'urgent')],
            confirmed: [],
            preparing: Array.from({ length: 12 }, (_, idx) => makeTicket(idx + 10, 'preparing', idx === 0 ? 'high' : 'normal')),
            ready: [],
        };

        const wrapper = mount(KitchenBoard, {
            props: {
                columns,
                autoScroll: false,
                darkMode: true,
                density: 'comfortable',
                canOperateOrders: true,
                canOperateItems: true,
                canReopenItems: true,
                canOverrideReady: true,
                canCancelOrders: true,
            },
            global: { plugins: [i18n] },
        });

        const html = wrapper.text();
        expect(html).toContain('New Orders');
        expect(html).toContain('Confirmed');
        expect(html).toContain('Preparing');
        expect(html).toContain('Ready');
        expect(html).toContain('#KDS-101');
        expect(html).toContain('Urgent');
        expect(html).toContain('Delayed (+4m)');
        expect(html).toContain('Burger 1');
        expect(html).toContain('No tickets in this stage');

        // Zero unicode emojis anywhere in rendered output
        const emojiRegex = /[\u{1F300}-\u{1FAFF}\u{2600}-\u{27BF}]/u;
        expect(emojiRegex.test(html)).toBe(false);
    });

    it('renders Arabic RTL and French localization cleanly', async () => {
        const columns: KitchenBoardPayload['columns'] = {
            new: [makeTicket(1, 'new')],
            confirmed: [],
            preparing: [],
            ready: [],
        };

        i18n.global.locale.value = 'ar';
        applyDocumentLocale('ar');

        const wrapper = mount(KitchenBoard, {
            props: {
                columns,
                autoScroll: false,
                darkMode: false,
                density: 'compact',
                canOperateOrders: true,
                canOperateItems: true,
                canReopenItems: false,
                canOverrideReady: false,
                canCancelOrders: false,
            },
            global: { plugins: [i18n] },
        });

        expect(document.documentElement.dir).toBe('rtl');
        expect(wrapper.text()).toContain('برغر 1');
        expect(wrapper.text()).toContain('المشويات');

        i18n.global.locale.value = 'fr';
        applyDocumentLocale('fr');
        await wrapper.vm.$nextTick();
        expect(document.documentElement.dir).toBe('ltr');
        expect(wrapper.text()).toContain('Burger FR 1');
    });
});
