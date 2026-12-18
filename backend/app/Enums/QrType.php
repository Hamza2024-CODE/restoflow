<?php

namespace App\Enums;

enum QrType: string
{
    case RESTAURANT = 'restaurant';
    case TABLE = 'table';
    case TAKEAWAY = 'takeaway';
    case CAMPAIGN = 'campaign';
}
