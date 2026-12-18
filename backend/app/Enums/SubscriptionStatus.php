<?php

namespace App\Enums;

enum SubscriptionStatus: string
{
    case PENDING = 'pending';
    case APPROVED = 'approved';
    case TRIAL = 'trial';
    case ACTIVE = 'active';
    case PAST_DUE = 'past_due';
    case GRACE_PERIOD = 'grace_period';
    case EXPIRED = 'expired';
    case SUSPENDED = 'suspended';
    case CANCELLED = 'cancelled';

    public function allowsOperations(): bool
    {
        return in_array($this, [
            self::APPROVED,
            self::TRIAL,
            self::ACTIVE,
            self::PAST_DUE,
            self::GRACE_PERIOD,
        ], true);
    }

    public function canTransitionTo(self $next): bool
    {
        if ($this === $next) {
            return true;
        }

        return match ($this) {
            self::PENDING => in_array($next, [self::APPROVED, self::TRIAL, self::ACTIVE, self::CANCELLED], true),
            self::APPROVED => in_array($next, [self::ACTIVE, self::TRIAL, self::PAST_DUE, self::SUSPENDED, self::CANCELLED, self::EXPIRED], true),
            self::TRIAL => in_array($next, [self::ACTIVE, self::PAST_DUE, self::EXPIRED, self::CANCELLED, self::SUSPENDED], true),
            self::ACTIVE => in_array($next, [self::PAST_DUE, self::GRACE_PERIOD, self::EXPIRED, self::SUSPENDED, self::CANCELLED], true),
            self::PAST_DUE => in_array($next, [self::ACTIVE, self::GRACE_PERIOD, self::SUSPENDED, self::CANCELLED, self::EXPIRED], true),
            self::GRACE_PERIOD => in_array($next, [self::ACTIVE, self::SUSPENDED, self::EXPIRED, self::CANCELLED], true),
            self::SUSPENDED => in_array($next, [self::ACTIVE, self::CANCELLED, self::EXPIRED], true),
            self::EXPIRED => in_array($next, [self::ACTIVE, self::TRIAL, self::CANCELLED], true),
            self::CANCELLED => in_array($next, [self::ACTIVE], true),
        };
    }
}
