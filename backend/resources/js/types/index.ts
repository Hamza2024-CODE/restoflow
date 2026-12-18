export type LocaleCode = 'en' | 'fr' | 'ar';

export type AccountScope = 'platform_developer' | 'tenant_member';

export interface LocalizedText {
    en?: string;
    fr?: string;
    ar?: string;
    [key: string]: string | undefined;
}

export interface UserSummary {
    id: number;
    uuid: string;
    name: string;
    email: string;
    phone: string | null;
    account_scope: AccountScope;
    status: string;
    locale: LocaleCode;
    mfa_enabled: boolean;
    last_login_at: string | null;
}

export interface RestaurantSummary {
    id: number;
    uuid: string;
    slug: string;
    name: string;
    translations: Record<string, { name?: string; description?: string }> | null;
    email: string;
    phone: string;
    secondary_phone?: string | null;
    website?: string | null;
    address_line?: string | null;
    city: string | null;
    logo_path?: string | null;
    cover_path?: string | null;
    metadata?: {
        cuisine_type?: string | null;
        instagram_url?: string | null;
        facebook_url?: string | null;
        maps_url?: string | null;
    } | null;
    country_code: string;
    currency_code: string;
    currency_minor_unit: number;
    default_locale: LocaleCode;
    timezone: string;
    status: string;
    created_at: string | null;
}

export interface MembershipSummary {
    restaurant_id: number;
    restaurant_slug: string;
    restaurant_name: string;
    restaurant_status: string;
    role: string;
}

export interface PlanSummary {
    id: number;
    code: string;
    name: LocalizedText;
    description: LocalizedText;
    price_monthly_minor: number;
    price_yearly_minor: number;
    price_monthly_formatted: string;
    price_yearly_formatted: string;
    currency_code: string;
    trial_days: number;
    quotas: {
        max_menus: number;
        max_products: number;
        max_staff: number;
        max_tables: number;
    };
    features: Record<string, boolean>;
    is_featured: boolean;
}

export interface HealthResponse {
    status: string;
    service: string;
    api_version: string;
    locale: LocaleCode;
    direction: 'ltr' | 'rtl';
    realtime_driver: string;
}

export interface MenuSectionConfig {
    id: string;
    type: 'header' | 'banner' | 'featured_row' | 'category_nav' | 'product_grid' | 'promo_block' | 'footer';
    visible: boolean;
    show_logo?: boolean;
    show_search?: boolean;
    show_hours?: boolean;
    title?: LocalizedText;
    subtitle?: LocalizedText;
}

export interface MenuStudioConfig {
    schema_version: 1;
    tier?: 'standard' | 'pro';
    palette: {
        background: string;
        surface: string;
        primary: string;
        accent: string;
        text: string;
        muted: string;
    };
    typography: {
        heading_font: string;
        body_font: string;
        arabic_font: string;
    };
    layout: {
        category_style: 'sticky_pills' | 'tabs_underline' | 'sidebar_list';
        card_style: 'elevated_horizontal' | 'bordered_compact' | 'clean_photo_card' | 'minimal_text';
        image_position: 'left' | 'right' | 'top' | 'hidden';
        button_style?: 'rounded' | 'pill' | 'sharp';
        columns_desktop: number;
        columns_tv?: number;
        show_logo?: boolean;
        show_search?: boolean;
        show_prices?: boolean;
        show_descriptions?: boolean;
        show_prep_time?: boolean;
    };
    branding?: {
        logo_position?: 'start' | 'center';
        banner_image_path?: string | null;
        banner_title?: LocalizedText;
        banner_subtitle?: LocalizedText;
    };
    sections: MenuSectionConfig[];
    animations: {
        preset: 'none' | 'subtle_fade' | 'slide_up' | 'scale_in';
        duration_ms: number;
    };
}

export interface MenuThemeSummary {
    id: number;
    code: string;
    name: string;
    description: string | null;
    tier: 'standard' | 'pro';
    allowed_for_plan: boolean;
    default_schema: MenuStudioConfig;
}

export interface MenuVersionRecord {
    id: number;
    menu_id: number;
    version_number: number;
    config_json: MenuStudioConfig;
    change_summary: string | null;
    is_published: boolean;
    created_at: string;
    author?: { id: number; name: string; email: string } | null;
}

export interface MenuSummary {
    id: number;
    uuid: string;
    restaurant_id: number;
    theme_id: number | null;
    name: LocalizedText;
    slug: string;
    description: LocalizedText | null;
    is_default: boolean;
    is_active: boolean;
    status: 'draft' | 'published' | 'archived';
    display_mode: 'standard' | 'tv_signage' | 'kiosk';
    default_locale: LocaleCode;
    availability_schedule: {
        enabled?: boolean;
        days?: string[];
        start?: string;
        end?: string;
    } | null;
    seo_meta: {
        title?: LocalizedText;
        description?: LocalizedText;
    } | null;
    draft_config: MenuStudioConfig | null;
    published_config: MenuStudioConfig | null;
    published_version: number | null;
    published_at: string | null;
    versions_count?: number;
    menu_categories_count?: number;
    menu_products_count?: number;
    theme?: { id: number; code: string; name: string; default_schema?: MenuStudioConfig } | null;
    versions?: MenuVersionRecord[];
}

export interface PublicMenuVariation {
    id: number;
    name: LocalizedText;
    pricing_mode: 'override' | 'delta';
    price_minor: number | null;
    price_delta_minor: number | null;
    is_default: boolean;
}

export interface PublicMenuExtra {
    id: number;
    extra_group_name: LocalizedText | null;
    name: LocalizedText;
    price_minor: number;
    max_quantity: number;
}

export interface PublicMenuProduct {
    uuid: string;
    name: LocalizedText;
    description: LocalizedText | null;
    base_price_minor: number;
    compare_at_price_minor: number | null;
    prep_time_minutes: number | null;
    calories: number | null;
    allergens: string[];
    tags: string[];
    model_3d_path?: string | null;
    model_3d_poster_path?: string | null;
    model_3d_config?: { auto_rotate?: boolean; scale?: number } | null;
    is_available: boolean;
    is_featured: boolean;
    images: Array<{ path: string; alt_text: string | null; is_primary: boolean }>;
    variations: PublicMenuVariation[];
    extras: PublicMenuExtra[];
}

export interface PublicMenuCategory {
    id: number;
    name: LocalizedText;
    description: LocalizedText | null;
    image_path: string | null;
    products: PublicMenuProduct[];
}

export interface PublicMenuPayload {
    restaurant: {
        slug: string;
        name: string;
        translations: Record<string, { name?: string; description?: string }> | null;
        logo_path: string | null;
        cover_path: string | null;
        city: string | null;
        address_line: string | null;
        phone: string | null;
        currency_code: string;
        currency_minor_unit: number;
        default_locale: LocaleCode;
        opening_hours: Record<string, any> | null;
    };
    menu: {
        uuid: string;
        slug: string;
        name: LocalizedText;
        description: LocalizedText | null;
        display_mode: 'standard' | 'tv_signage' | 'kiosk';
        default_locale: LocaleCode;
        published_version: number | null;
        published_at: string | null;
        config: MenuStudioConfig;
    };
    available_menus: Array<{
        slug: string;
        name: LocalizedText;
        display_mode: string;
    }>;
    categories: PublicMenuCategory[];
    ordering?: OrderingCapabilities;
    seo: {
        title: string;
        description: string;
        canonical_url: string;
        og_image: string | null;
    };
}

export interface OrderingCapabilities {
    allow_dine_in: boolean;
    allow_takeaway: boolean;
    allow_pickup: boolean;
    require_customer_phone: boolean;
    cash_payment_enabled: boolean;
    online_payment_enabled: boolean;
    tax_rate_bps: number;
    tax_inclusive: boolean;
    service_charge_bps: number;
}

export interface PublicQrPayload extends PublicMenuPayload {
    qr: {
        uuid: string;
        token: string;
        qr_type: 'restaurant' | 'table' | 'takeaway' | 'campaign';
        label: string;
        table: {
            code: string;
            name: LocalizedText;
            zone: string | null;
            capacity: number;
            status: string;
        } | null;
    };
    ordering: OrderingCapabilities;
}

export interface CartSelectionPayload {
    product: PublicMenuProduct;
    variation: PublicMenuVariation | null;
    extras: Array<{ extra: PublicMenuExtra; quantity: number }>;
    quantity: number;
    notes: string;
    unitPriceMinor: number;
    extrasUnitMinor: number;
}

export interface PublicOrderItemSummary {
    product_name: LocalizedText;
    variation_name: LocalizedText | null;
    unit_price_minor: number;
    extras_unit_minor: number;
    quantity: number;
    line_total_minor: number;
    extras: Array<{ id: number; name: LocalizedText; unit_price_minor: number; quantity: number; total_minor: number }>;
    notes: string | null;
}

export interface PublicTrackedOrder {
    uuid: string;
    order_number: string;
    tracking_token: string;
    tracking_url: string;
    order_type: 'dine_in' | 'takeaway' | 'pickup';
    status: 'pending' | 'accepted' | 'preparing' | 'ready' | 'completed' | 'rejected' | 'cancelled';
    customer_name: string;
    customer_phone_masked: string | null;
    table_label: string | null;
    currency_code: string;
    currency_minor_unit: number;
    subtotal_minor: number;
    discount_minor: number;
    tax_minor: number;
    service_charge_minor: number;
    total_minor: number;
    payment_method: string;
    payment_status: string;
    estimated_prep_minutes: number | null;
    rejection_reason: string | null;
    locale: LocaleCode;
    created_at: string;
    can_customer_cancel: boolean;
    restaurant: {
        slug: string;
        name: string;
        translations: Record<string, { name?: string; description?: string }> | null;
        phone: string | null;
        city: string | null;
        address_line: string | null;
    } | null;
    items: PublicOrderItemSummary[];
    status_history: Array<{
        from_status: string | null;
        to_status: string;
        actor_type: string;
        note: string | null;
        changed_at: string;
    }>;
}

export interface RestaurantTableRecord {
    id: number;
    code: string;
    name: LocalizedText;
    zone: string | null;
    capacity: number;
    status: 'available' | 'occupied' | 'reserved' | 'disabled';
    is_active: boolean;
    sort_order: number;
    active_qr_count?: number;
}

export interface QrCodeRecord {
    id: number;
    uuid: string;
    qr_type: 'restaurant' | 'table' | 'takeaway' | 'campaign';
    label: string;
    token: string;
    target_path: string;
    public_url?: string;
    svg_preview?: string;
    scan_count: number;
    last_scanned_at: string | null;
    is_active: boolean;
    revoked_at: string | null;
    table?: { id: number; code: string; name: LocalizedText; zone: string | null; capacity?: number; status: string; is_active: boolean } | null;
    menu?: { id: number; slug: string; name: LocalizedText; status: string; published_config?: MenuStudioConfig | null; draft_config?: MenuStudioConfig | null } | null;
}

export interface TenantOrderRecord {
    id: number;
    uuid: string;
    order_number: string;
    order_type: 'dine_in' | 'takeaway' | 'pickup';
    status: 'pending' | 'accepted' | 'preparing' | 'ready' | 'completed' | 'rejected' | 'cancelled';
    priority: string;
    customer_name: string;
    customer_phone: string | null;
    table_label_snapshot: string | null;
    currency_code: string;
    subtotal_minor: number;
    discount_minor: number;
    tax_minor: number;
    service_charge_minor: number;
    total_minor: number;
    payment_method: string;
    payment_status: string;
    customer_notes: string | null;
    rejection_reason: string | null;
    estimated_prep_minutes: number | null;
    created_at: string;
    items: Array<{
        id: number;
        product_name_snapshot: LocalizedText;
        variation_name_snapshot: LocalizedText | null;
        unit_price_minor: number;
        extras_unit_minor: number;
        quantity: number;
        line_total_minor: number;
        extras_snapshot: Array<{ id: number; name: LocalizedText; quantity: number; total_minor: number }> | null;
        notes: string | null;
    }>;
    status_history?: Array<{
        id: number;
        from_status: string | null;
        to_status: string;
        actor_type: string;
        note: string | null;
        changed_at: string;
        actor?: { id: number; name: string } | null;
    }>;
}
