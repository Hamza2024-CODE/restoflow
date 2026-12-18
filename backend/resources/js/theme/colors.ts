export const ROS_COLORS = {
    primary: '#3B82F6',
    success: '#10B981',
    warning: '#F59E0B',
    danger: '#EF4444',
    info: '#06B6D4',
    backgroundLight: '#F8FAFC',
    surfaceLight: '#FFFFFF',
    textPrimary: '#0F172A',
    textSecondary: '#64748B',
    border: '#E2E8F0',
    backgroundDark: '#0F172A',
} as const;

export type SemanticOrderStatusKey =
    | 'new'
    | 'pending'
    | 'confirmed'
    | 'preparing'
    | 'ready'
    | 'delivered'
    | 'cancelled'
    | 'late';

export interface SemanticStatusMeta {
    color: string;
    bgClass: string;
    textClass: string;
    borderClass: string;
    icon: string;
}

export const ORDER_STATUS_SEMANTICS: Record<SemanticOrderStatusKey, SemanticStatusMeta> = {
    new: {
        color: '#3B82F6',
        bgClass: 'bg-blue-500/10',
        textClass: 'text-blue-600 dark:text-blue-400',
        borderClass: 'border-blue-500/30',
        icon: 'Sparkles',
    },
    pending: {
        color: '#8B5CF6',
        bgClass: 'bg-violet-500/10',
        textClass: 'text-violet-600 dark:text-violet-400',
        borderClass: 'border-violet-500/30',
        icon: 'Clock',
    },
    confirmed: {
        color: '#06B6D4',
        bgClass: 'bg-cyan-500/10',
        textClass: 'text-cyan-600 dark:text-cyan-400',
        borderClass: 'border-cyan-500/30',
        icon: 'CheckCircle2',
    },
    preparing: {
        color: '#F59E0B',
        bgClass: 'bg-amber-500/10',
        textClass: 'text-amber-600 dark:text-amber-400',
        borderClass: 'border-amber-500/30',
        icon: 'Flame',
    },
    ready: {
        color: '#10B981',
        bgClass: 'bg-emerald-500/10',
        textClass: 'text-emerald-600 dark:text-emerald-400',
        borderClass: 'border-emerald-500/30',
        icon: 'BellRing',
    },
    delivered: {
        color: '#059669',
        bgClass: 'bg-emerald-600/10',
        textClass: 'text-emerald-700 dark:text-emerald-300',
        borderClass: 'border-emerald-600/30',
        icon: 'PackageCheck',
    },
    cancelled: {
        color: '#EF4444',
        bgClass: 'bg-red-500/10',
        textClass: 'text-red-600 dark:text-red-400',
        borderClass: 'border-red-500/30',
        icon: 'XCircle',
    },
    late: {
        color: '#DC2626',
        bgClass: 'bg-red-600/15',
        textClass: 'text-red-700 dark:text-red-300',
        borderClass: 'border-red-600/40',
        icon: 'AlertTriangle',
    },
};
