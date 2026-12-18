import { describe, it, expect, beforeEach } from 'vitest';
import { mount } from '@vue/test-utils';
import { i18n } from '@/i18n';
import KitchenOrderCard from '@/components/kitchen/KitchenOrderCard.vue';
import type { KitchenOrderTicket } from '@/services/kitchenService';

function samplePreparingTicket(allCompleted: boolean): KitchenOrderTicket {
    return {
        uuid: 'order-uuid-wf',
        order_number: 'ORD-555',
        order_type: 'dine_in',
        status: 'preparing',
        column: 'preparing',
        priority: 'high',
        priority_score: 215,
        priority_reason: 'manual_high',
        table_label: 'T-08',
        table_zone: 'Main',
        customer_name: 'Lina',
        customer_notes: 'Allergy: Peanuts',
        kitchen_notes: null,
        estimated_prep_minutes: 15,
        elapsed_waiting_seconds: 240,
        prep_elapsed_seconds: 120,
        delay_minutes: 0,
        is_delayed: false,
        created_at: new Date().toISOString(),
        kitchen_received_at: new Date().toISOString(),
        accepted_at: new Date().toISOString(),
        preparing_at: new Date().toISOString(),
        ready_at: null,
        kds_updated_at: new Date().toISOString(),
        items_progress: {
            total: 1,
            completed: allCompleted ? 1 : 0,
            preparing: allCompleted ? 0 : 1,
            all_completed: allCompleted,
        },
        items: [
            {
                id: 77,
                product_name: { en: 'Tajine Zitoune' },
                variation_name: null,
                quantity: 1,
                extras: [],
                notes: null,
                kitchen_status: allCompleted ? 'completed' : 'preparing',
                requires_kitchen: true,
                station: { uuid: 'st-hot', code: 'HOT', name: { en: 'Hot Kitchen' }, color: '#F59E0B', icon: 'Flame' },
                started_at: new Date().toISOString(),
                completed_at: allCompleted ? new Date().toISOString() : null,
                prep_duration_seconds: allCompleted ? 120 : null,
            },
        ],
    };
}

describe('KitchenOrderCard & Item Workflow UI', () => {
    beforeEach(() => {
        i18n.global.locale.value = 'en';
    });

    it('enforces incomplete-item ready lock for workers and permits override for managers', async () => {
        // Worker without override permission sees disabled Ready button + warning
        const workerWrapper = mount(KitchenOrderCard, {
            props: {
                ticket: samplePreparingTicket(false),
                canOperateOrders: true,
                canOperateItems: true,
                canReopenItems: false,
                canOverrideReady: false,
                canCancelOrders: false,
                darkMode: true,
                compact: false,
            },
            global: { plugins: [i18n] },
        });

        expect(workerWrapper.text()).toContain('Complete all items first or authorize override');
        const readyBtn = workerWrapper.findAll('button').find((b) => b.text().includes('Mark Ready'));
        expect(readyBtn?.attributes('disabled')).toBeDefined();

        // Click item Done -> emits complete-item with item ID 77
        const doneBtn = workerWrapper.findAll('button').find((b) => b.text().includes('Done'));
        await doneBtn!.trigger('click');
        expect(workerWrapper.emitted('complete-item')).toEqual([[77]]);

        // Manager with override permission sees Override & Ready and emits override flag = true
        const mgrWrapper = mount(KitchenOrderCard, {
            props: {
                ticket: samplePreparingTicket(false),
                canOperateOrders: true,
                canOperateItems: true,
                canReopenItems: true,
                canOverrideReady: true,
                canCancelOrders: true,
                darkMode: true,
                compact: false,
            },
            global: { plugins: [i18n] },
        });

        const overrideBtn = mgrWrapper.findAll('button').find((b) => b.text().includes('Override & Ready'));
        expect(overrideBtn).toBeDefined();
        await overrideBtn!.trigger('click');
        expect(mgrWrapper.emitted('ready-order')).toEqual([['order-uuid-wf', true]]);
    });

    it('allows authorized manager to reopen completed items and hides mutations for read-only roles', async () => {
        const mgrCompleted = mount(KitchenOrderCard, {
            props: {
                ticket: samplePreparingTicket(true),
                canOperateOrders: true,
                canOperateItems: true,
                canReopenItems: true,
                canOverrideReady: true,
                canCancelOrders: true,
                darkMode: true,
                compact: false,
            },
            global: { plugins: [i18n] },
        });

        const reopenBtn = mgrCompleted.findAll('button').find((b) => b.text().includes('Reopen'));
        expect(reopenBtn).toBeDefined();
        await reopenBtn!.trigger('click');
        expect(mgrCompleted.emitted('reopen-item')).toEqual([[77]]);

        const readonlyWrapper = mount(KitchenOrderCard, {
            props: {
                ticket: samplePreparingTicket(true),
                canOperateOrders: false,
                canOperateItems: false,
                canReopenItems: false,
                canOverrideReady: false,
                canCancelOrders: false,
                darkMode: false,
                compact: false,
            },
            global: { plugins: [i18n] },
        });

        expect(readonlyWrapper.findAll('button')).toHaveLength(0);
    });
});
