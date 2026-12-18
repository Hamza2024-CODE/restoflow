import { api } from '@/services/api';
import type { LocalizedText } from '@/types';

export type SignageResolution = '1920x1080' | '2560x1440' | '3840x2160';
export type SignageTheme = 'dark_bistro' | 'warm_editorial' | 'clean_light' | 'high_contrast_kds';
export type SignageTransition = 'fade' | 'slide' | 'none';

export interface SignageSlideRecord {
    id?: number;
    uuid: string;
    slide_type: 'featured_menu' | 'category_spotlight' | 'promo_banner' | 'kitchen_queue';
    title: LocalizedText;
    subtitle: LocalizedText | null;
    badge_text: LocalizedText | null;
    category_id: number | null;
    product_ids: number[];
    image_url: string | null;
    duration_seconds: number;
    sort_order?: number;
    is_active?: boolean;
}

export interface SignageScreenRecord {
    id: number;
    uuid: string;
    name: string;
    code: string;
    public_token: string;
    menu_id: number | null;
    resolution_preset: SignageResolution;
    orientation: 'landscape' | 'portrait';
    theme_preset: SignageTheme;
    locale: string;
    slide_duration_seconds: number;
    transition_style: SignageTransition;
    refresh_interval_seconds: number;
    is_active: boolean;
    show_prices: boolean;
    show_qr_order_callout: boolean;
    show_kitchen_ready_strip: boolean;
    last_ping_at: string | null;
    slides?: SignageSlideRecord[];
}

export interface PublicDisplayPayload {
    screen: Omit<SignageScreenRecord, 'id' | 'public_token' | 'menu_id' | 'last_ping_at' | 'slides'>;
    restaurant: {
        name: string;
        translations: Record<string, { name?: string }> | null;
        currency_code: string;
        currency_minor_unit: number;
        default_locale: string;
        qr_path: string;
    };
    categories: Array<{
        id: number;
        name: LocalizedText;
        products: Array<{
            id: number;
            name: LocalizedText;
            description: LocalizedText;
            base_price_minor: number;
            is_featured: boolean;
            prep_time_minutes: number | null;
            image_url: string;
        }>;
    }>;
    slides: SignageSlideRecord[];
    kitchen_queue: Array<{ order_number: string; status: string; order_type: string }>;
    server_time: string;
}

export async function listSignageScreens(): Promise<SignageScreenRecord[]> {
    const res = await api.get<{ data: SignageScreenRecord[] }>('/restaurant/signage/screens');
    return res.data.data;
}

export async function createSignageScreen(payload: Partial<SignageScreenRecord>): Promise<SignageScreenRecord> {
    const res = await api.post<{ data: SignageScreenRecord }>('/restaurant/signage/screens', payload);
    return res.data.data;
}

export async function updateSignageScreen(uuid: string, payload: Partial<SignageScreenRecord>): Promise<SignageScreenRecord> {
    const res = await api.patch<{ data: SignageScreenRecord }>(`/restaurant/signage/screens/${uuid}`, payload);
    return res.data.data;
}

export async function rotateSignageToken(uuid: string): Promise<SignageScreenRecord> {
    const res = await api.post<{ data: SignageScreenRecord }>(`/restaurant/signage/screens/${uuid}/rotate-token`);
    return res.data.data;
}

export async function addSignageSlide(
    screenUuid: string,
    payload: {
        slide_type: SignageSlideRecord['slide_type'];
        title: { en: string; fr?: string; ar?: string };
        subtitle?: { en?: string; fr?: string; ar?: string };
        image_url?: string;
        duration_seconds?: number;
    }
): Promise<SignageSlideRecord> {
    const res = await api.post<{ data: SignageSlideRecord }>(`/restaurant/signage/screens/${screenUuid}/slides`, payload);
    return res.data.data;
}

export async function deleteSignageSlide(screenUuid: string, slideId: number): Promise<void> {
    await api.delete(`/restaurant/signage/screens/${screenUuid}/slides/${slideId}`);
}

export async function fetchPublicDisplay(token: string): Promise<PublicDisplayPayload> {
    const res = await api.get<{ data: PublicDisplayPayload }>(`/public/display/${token}`);
    return res.data.data;
}
