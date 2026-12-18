<?php

namespace App\Enums;

enum OrderStatus: string
{
    case PENDING = 'pending';
    case ACCEPTED = 'accepted';
    case PREPARING = 'preparing';
    case READY = 'ready';
    case COMPLETED = 'completed';
    case REJECTED = 'rejected';
    case CANCELLED = 'cancelled';

    /**
     * Enforces valid order state transitions server-side.
     */
    public function canTransitionTo(self $next): bool
    {
        return match ($this) {
            self::PENDING => in_array($next, [self::ACCEPTED, self::PREPARING, self::REJECTED, self::CANCELLED], true),
            self::ACCEPTED => in_array($next, [self::PREPARING, self::READY, self::CANCELLED], true),
            self::PREPARING => in_array($next, [self::READY, self::CANCELLED], true),
            self::READY => in_array($next, [self::COMPLETED, self::CANCELLED], true),
            self::COMPLETED, self::REJECTED, self::CANCELLED => false,
        };
    }

    public function isTerminal(): bool
    {
        return in_array($this, [self::COMPLETED, self::REJECTED, self::CANCELLED], true);
    }

    public function kdsColumn(): string
    {
        return match ($this) {
            self::PENDING => 'new',
            self::ACCEPTED => 'confirmed',
            self::PREPARING => 'preparing',
            self::READY => 'ready',
            self::COMPLETED => 'delivered',
            self::REJECTED, self::CANCELLED => 'cancelled',
        };
    }
}
