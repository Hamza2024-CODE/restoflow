import { defineStore } from 'pinia';
import { ref, computed } from 'vue';
import { api } from '@/services/api';
import type { MembershipSummary, RestaurantSummary, UserSummary } from '@/types';

export const useAuthStore = defineStore('auth', () => {
    const tenantToken = ref<string | null>(localStorage.getItem('ros_tenant_token'));
    const devToken = ref<string | null>(localStorage.getItem('ros_dev_token'));

    const tenantUser = ref<UserSummary | null>(null);
    const activeRestaurant = ref<RestaurantSummary | null>(null);
    const activeRole = ref<string | null>(null);
    const tenantPermissions = ref<string[]>([]);
    const memberships = ref<MembershipSummary[]>([]);

    const devUser = ref<UserSummary | null>(null);
    const devRoles = ref<string[]>([]);
    const devPermissions = ref<string[]>([]);

    const isTenantAuthenticated = computed(() => Boolean(tenantToken.value));
    const isDeveloperAuthenticated = computed(() => Boolean(devToken.value));

    function setTenantSession(payload: {
        token: string;
        user: UserSummary;
        restaurant: RestaurantSummary;
        role: string;
        permissions: string[];
        memberships: MembershipSummary[];
    }): void {
        tenantToken.value = payload.token;
        tenantUser.value = payload.user;
        activeRestaurant.value = payload.restaurant;
        activeRole.value = payload.role;
        tenantPermissions.value = payload.permissions;
        memberships.value = payload.memberships;

        localStorage.setItem('ros_tenant_token', payload.token);
        localStorage.setItem('ros_active_restaurant_id', String(payload.restaurant.id));
    }

    function setDeveloperSession(payload: {
        token: string;
        user: UserSummary;
        permissions: string[];
        roles?: string[];
    }): void {
        devToken.value = payload.token;
        devUser.value = payload.user;
        devPermissions.value = payload.permissions;
        devRoles.value = payload.roles ?? [];

        localStorage.setItem('ros_dev_token', payload.token);
    }

    async function fetchTenantContext(): Promise<void> {
        if (!tenantToken.value) return;
        const { data } = await api.get('/restaurant/context');
        activeRestaurant.value = data.restaurant;
        activeRole.value = data.role;
        tenantPermissions.value = data.permissions;
        if (!tenantUser.value) {
            const me = await api.get('/auth/me');
            tenantUser.value = me.data.user;
            memberships.value = me.data.memberships;
        }
    }

    async function fetchDeveloperContext(): Promise<void> {
        if (!devToken.value) return;
        const { data } = await api.get('/developer/me');
        devUser.value = data.user;
        devRoles.value = data.roles;
        devPermissions.value = data.permissions;
    }

    async function logoutTenant(): Promise<void> {
        try {
            if (tenantToken.value) {
                await api.post('/auth/logout');
            }
        } finally {
            tenantToken.value = null;
            tenantUser.value = null;
            activeRestaurant.value = null;
            activeRole.value = null;
            tenantPermissions.value = [];
            memberships.value = [];
            localStorage.removeItem('ros_tenant_token');
            localStorage.removeItem('ros_active_restaurant_id');
        }
    }

    async function logoutDeveloper(): Promise<void> {
        try {
            if (devToken.value) {
                await api.post('/developer/auth/logout');
            }
        } finally {
            devToken.value = null;
            devUser.value = null;
            devRoles.value = [];
            devPermissions.value = [];
            localStorage.removeItem('ros_dev_token');
        }
    }

    return {
        tenantToken,
        devToken,
        tenantUser,
        activeRestaurant,
        activeRole,
        tenantPermissions,
        memberships,
        devUser,
        devRoles,
        devPermissions,
        isTenantAuthenticated,
        isDeveloperAuthenticated,
        setTenantSession,
        setDeveloperSession,
        fetchTenantContext,
        fetchDeveloperContext,
        logoutTenant,
        logoutDeveloper,
    };
});
