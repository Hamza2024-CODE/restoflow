<?php

namespace App\Enums;

enum ClientApp: string
{
    case WEB = 'web';
    case MANAGER_ANDROID = 'manager_android';
    case KITCHEN_ANDROID = 'kitchen_android';

    public function requiredPackageId(): ?string
    {
        return match ($this) {
            self::MANAGER_ANDROID => 'com.restaurantos.manager',
            self::KITCHEN_ANDROID => 'com.restaurantos.kitchen',
            self::WEB => null,
        };
    }
}
