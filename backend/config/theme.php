<?php

return [
    'palette' => [
        'primary' => '#3B82F6',
        'success' => '#10B981',
        'warning' => '#F59E0B',
        'danger' => '#EF4444',
        'info' => '#06B6D4',
        'background_light' => '#F8FAFC',
        'surface_light' => '#FFFFFF',
        'text_primary' => '#0F172A',
        'text_secondary' => '#64748B',
        'border' => '#E2E8F0',
        'background_dark' => '#0F172A',
    ],

    'order_statuses' => [
        'new' => ['color' => '#3B82F6', 'icon' => 'sparkles'],
        'pending' => ['color' => '#8B5CF6', 'icon' => 'clock'],
        'confirmed' => ['color' => '#06B6D4', 'icon' => 'check-circle-2'],
        'preparing' => ['color' => '#F59E0B', 'icon' => 'flame'],
        'ready' => ['color' => '#10B981', 'icon' => 'bell-ring'],
        'delivered' => ['color' => '#059669', 'icon' => 'package-check'],
        'cancelled' => ['color' => '#EF4444', 'icon' => 'x-circle'],
        'late' => ['color' => '#DC2626', 'icon' => 'alert-triangle'],
    ],
];
