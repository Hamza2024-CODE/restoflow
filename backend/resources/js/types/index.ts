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
    city: string | null;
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
    seo: {
        title: string;
        description: string;
        canonical_url: string;
        og_image: string | null;
    };
}
