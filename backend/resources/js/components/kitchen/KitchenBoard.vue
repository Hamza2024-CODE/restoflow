<script setup lang="ts">
import { computed } from 'vue';
import KitchenColumn from '@/components/kitchen/KitchenColumn.vue';
import type { KdsColumnKey, KitchenBoardPayload } from '@/services/kitchenService';

const props = withDefaults(
    defineProps<{
        columns: KitchenBoardPayload['columns'];
        focusedColumn?: KdsColumnKey | null;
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
        focusedColumn: null,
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
const visibleColumns = computed(() =>
    props.focusedColumn ? columnOrder.filter((c) => c === props.focusedColumn) : columnOrder
);
</script>

<template>
    <div
        class="grid gap-3 2xl:gap-4"
        :class="focusedColumn ? 'grid-cols-1' : 'grid-cols-1 md:grid-cols-2 xl:grid-cols-4'"
    >
        <KitchenColumn
            v-for="colKey in visibleColumns"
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
