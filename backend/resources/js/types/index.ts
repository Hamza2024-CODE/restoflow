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
