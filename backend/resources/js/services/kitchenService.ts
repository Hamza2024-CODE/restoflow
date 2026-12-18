import { api } from '@/services/api';
import type { LocalizedText } from '@/types';

export type KdsPriorityLevel = 'normal' | 'high' | 'urgent';
export type KdsColumnKey = 'new' | 'confirmed' | 'preparing' | 'ready';
export type KdsItemStatus = 'pending' | 'preparing' | 'completed';

export interface KitchenStationSummary {
    uuid: string;
    code: string;
    name: LocalizedText;
    color: string;
    icon: string;
    is_default: boolean;
    is_active: boolean;
    categories_count?: number;
    products_count?: number;
}

export interface KitchenStationManageRecord extends KitchenStationSummary {
    id: number;
    sort_order: number;
    categories?: Array<{ id: number; name: LocalizedText; kitchen_station_id: number | null }>;
    products?: Array<{ id: number; name: LocalizedText; kitchen_station_id: number | null }>;
}

export interface KitchenTicketItem {
    id: number;
    product_name: LocalizedText;
    variation_name: LocalizedText | null;
    quantity: number;
    extras: Array<{ id?: number; name: LocalizedText; quantity: number }>;
    notes: string | null;
    kitchen_status: KdsItemStatus;
    requires_kitchen: boolean;
    station: {
        uuid: string;
        code: string;
        name: LocalizedText;
        color: string;
        icon: string;
    };
    started_at: string | null;
    completed_at: string | null;
    prep_duration_seconds: number | null;
}

export interface KitchenOrderTicket {
    uuid: string;
    order_number: string;
    order_type: 'dine_in' | 'takeaway' | 'pickup';
    status: 'pending' | 'accepted' | 'preparing' | 'ready';
    column: KdsColumnKey;
    priority: KdsPriorityLevel;
    priority_score: number;
    priority_reason: string;
    table_label: string | null;
    table_zone: string | null;
    customer_name: string;
    customer_notes: string | null;
    kitchen_notes: string | null;
    estimated_prep_minutes: number;
    elapsed_waiting_seconds: number;
    prep_elapsed_seconds: number;
    delay_minutes: number;
    is_delayed: boolean;
    created_at: string;
    kitchen_received_at: string;
    accepted_at: string | null;
    preparing_at: string | null;
    ready_at: string | null;
    kds_updated_at: string;
    items_progress: {
        total: number;
        completed: number;
        preparing: number;
        all_completed: boolean;
    };
    items: KitchenTicketItem[];
}

export interface KitchenBoardPayload {
    board_version: string;
    server_now: string;
    transport: {
        driver: string;
        poll_interval_seconds: number;
        sound_enabled: boolean;
        sound_profile: string;
    };
    statistics: {
        active_total: number;
        new_count: number;
        confirmed_count: number;
        preparing_count: number;
        ready_count: number;
        delayed_count: number;
        urgent_count: number;
    };
    stations: KitchenStationSummary[];
    columns: {
        new: KitchenOrderTicket[];
        confirmed: KitchenOrderTicket[];
        preparing: KitchenOrderTicket[];
        ready: KitchenOrderTicket[];
    };
}

export interface KitchenMetricsPayload {
    generated_at: string;
    orders_by_status: {
        new: number;
        confirmed: number;
        preparing: number;
        ready: number;
        completed_today: number;
    };
    avg_item_prep_seconds: number;
    stations: Array<{
        station_uuid: string;
        code: string;
        name: LocalizedText;
        pending_items: number;
        preparing_items: number;
        completed_today: number;
        avg_prep_seconds: number;
    }>;
}

export interface KitchenBoardFilters {
    station_uuid?: string;
    order_type?: 'dine_in' | 'takeaway' | 'pickup' | '';
    priority?: KdsPriorityLevel | '';
}

export const kitchenService = {
    async getBoard(filters: KitchenBoardFilters = {}): Promise<KitchenBoardPayload> {
        const res = await api.get('/restaurant/kitchen/board', {
            params: {
                station_uuid: filters.station_uuid || undefined,
                order_type: filters.order_type || undefined,
                priority: filters.priority || undefined,
            },
        });
        return res.data.data;
    },

    async getMetrics(): Promise<KitchenMetricsPayload> {
        const res = await api.get('/restaurant/kitchen/metrics');
        return res.data.data;
    },

    async listStations(): Promise<KitchenStationManageRecord[]> {
        const res = await api.get('/restaurant/kitchen/stations');
        return res.data.data || [];
    },

    async createStation(payload: {
        code: string;
        name: LocalizedText;
        color?: string;
        icon?: string;
        is_default?: boolean;
        is_active?: boolean;
    }): Promise<KitchenStationManageRecord> {
        const res = await api.post('/restaurant/kitchen/stations', payload);
        return res.data.data;
    },

    async updateStation(stationUuid: string, payload: Partial<KitchenStationManageRecord>): Promise<KitchenStationManageRecord> {
        const res = await api.put(`/restaurant/kitchen/stations/${encodeURIComponent(stationUuid)}`, payload);
        return res.data.data;
    },

    async deleteStation(stationUuid: string): Promise<void> {
        await api.delete(`/restaurant/kitchen/stations/${encodeURIComponent(stationUuid)}`);
    },

    async assignStationItems(
        stationUuid: string,
        categoryIds: number[],
        productIds: number[]
    ): Promise<KitchenStationManageRecord> {
        const res = await api.put(`/restaurant/kitchen/stations/${encodeURIComponent(stationUuid)}/assignments`, {
            category_ids: categoryIds,
            product_ids: productIds,
        });
        return res.data.data;
    },

    async confirmOrder(orderUuid: string): Promise<void> {
        await api.post(`/restaurant/kitchen/orders/${encodeURIComponent(orderUuid)}/confirm`, {});
    },

    async startOrder(orderUuid: string): Promise<void> {
        await api.post(`/restaurant/kitchen/orders/${encodeURIComponent(orderUuid)}/start`, {});
    },

    async markOrderReady(orderUuid: string, overrideIncomplete = false): Promise<void> {
        await api.post(`/restaurant/kitchen/orders/${encodeURIComponent(orderUuid)}/ready`, {
            override_incomplete: overrideIncomplete,
        });
    },

    async deliverOrder(orderUuid: string): Promise<void> {
        await api.post(`/restaurant/kitchen/orders/${encodeURIComponent(orderUuid)}/deliver`, {});
    },

    async cancelOrder(orderUuid: string, reason: string): Promise<void> {
        await api.post(`/restaurant/kitchen/orders/${encodeURIComponent(orderUuid)}/cancel`, { reason });
    },

    async startItem(itemId: number): Promise<void> {
        await api.post(`/restaurant/kitchen/items/${itemId}/start`, {});
    },

    async completeItem(itemId: number): Promise<void> {
        await api.post(`/restaurant/kitchen/items/${itemId}/complete`, {});
    },

    async reopenItem(itemId: number, reason?: string): Promise<void> {
        await api.post(`/restaurant/kitchen/items/${itemId}/reopen`, { reason });
    },
};
