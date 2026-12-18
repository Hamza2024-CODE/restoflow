import axios from 'axios';

export const api = axios.create({
    baseURL: '/api/v1',
    headers: {
        Accept: 'application/json',
        'Content-Type': 'application/json',
    },
});

api.interceptors.request.use((config) => {
    const locale = localStorage.getItem('ros_locale') || 'en';
    config.headers.set('X-Locale', locale);

    const isDeveloperEndpoint = config.url?.startsWith('/developer');
    const tokenKey = isDeveloperEndpoint ? 'ros_dev_token' : 'ros_tenant_token';
    const token = localStorage.getItem(tokenKey);

    if (token) {
        config.headers.set('Authorization', `Bearer ${token}`);
    }

    const activeRestaurantId = localStorage.getItem('ros_active_restaurant_id');
    if (!isDeveloperEndpoint && activeRestaurantId) {
        config.headers.set('X-Restaurant-Id', activeRestaurantId);
    }

    return config;
});
