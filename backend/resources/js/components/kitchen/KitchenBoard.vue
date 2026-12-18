<script setup lang="ts">
import KitchenColumn from '@/components/kitchen/KitchenColumn.vue';
import type { KdsColumnKey, KitchenBoardPayload } from '@/services/kitchenService';

withDefaults(
    defineProps<{
        columns: KitchenBoardPayload['columns'];
        autoScroll: boolean;
        darkMode: boolean;
        density: 'comfortable' | 'compact';
        canOperateOrders: boolean;
        canOperateItems: boolean;
        canReopenItems: boolean;
        canOverrideReady: boolean;
        canCancelOrders: boolean;
        serverOffsetMs?: number;
        busyOrderUuid?: string | null;
        busyItemId?: number | null;
    }>(),
    {
        serverOffsetMs: 0,
        busyOrderUuid: null,
        busyItemId: null,
    }
);

const emit = defineEmits<{
    (e: 'confirm-order', uuid: string): void;
    (e: 'start-order', uuid: string): void;
    (e: 'ready-order', uuid: string, overrideIncomplete: boolean): void;
    (e: 'deliver-order', uuid: string): void;
    (e: 'cancel-order', uuid: string): void;
    (e: 'start-item', itemId: number): void;
    (e: 'complete-item', itemId: number): void;
    (e: 'reopen-item', itemId: number): void;
}>();

const columnOrder: KdsColumnKey[] = ['new', 'confirmed', 'preparing', 'ready'];
</script>

<template>
    <div class="grid grid-cols-1 gap-3 md:grid-cols-2 xl:grid-cols-4 2xl:gap-4">
        <KitchenColumn
            v-for="colKey in columnOrder"
            :key="colKey"
            :column-key="colKey"
            :tickets="columns[colKey] || []"
            :auto-scroll="autoScroll"
            :dark-mode="darkMode"
            :density="density"
            :can-operate-orders="canOperateOrders"
            :can-operate-items="canOperateItems"
            :can-reopen-items="canReopenItems"
            :can-override-ready="canOverrideReady"
            :can-cancel-orders="canCancelOrders"
            :server-offset-ms="serverOffsetMs"
            :busy-order-uuid="busyOrderUuid"
            :busy-item-id="busyItemId"
            @confirm-order="emit('confirm-order', $event)"
            @start-order="emit('start-order', $event)"
            @ready-order="(uuid, ov) => emit('ready-order', uuid, ov)"
            @deliver-order="emit('deliver-order', $event)"
            @cancel-order="emit('cancel-order', $event)"
            @start-item="emit('start-item', $event)"
            @complete-item="emit('complete-item', $event)"
            @reopen-item="emit('reopen-item', $event)"
        />
    </div>
</template>
