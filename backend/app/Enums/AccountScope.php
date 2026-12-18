<?php

namespace App\Enums;

enum AccountScope: string
{
    case PLATFORM_DEVELOPER = 'platform_developer';
    case TENANT_MEMBER = 'tenant_member';
}
