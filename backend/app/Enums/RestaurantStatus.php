<?php

namespace App\Enums;

enum RestaurantStatus: string
{
    case PENDING_APPROVAL = 'pending_approval';
    case APPROVED = 'approved';
    case ACTIVE = 'active';
    case SUSPENDED = 'suspended';
    case REJECTED = 'rejected';
    case ARCHIVED = 'archived';

    public function isOperational(): bool
    {
        return in_array($this, [self::APPROVED, self::ACTIVE], true);
    }
}
