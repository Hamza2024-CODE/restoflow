<?php

namespace App\Enums;

enum SupportedLocale: string
{
    case AR = 'ar';
    case FR = 'fr';
    case EN = 'en';

    public function direction(): string
    {
        return $this === self::AR ? 'rtl' : 'ltr';
    }

    public function label(): string
    {
        return match ($this) {
            self::AR => 'العربية',
            self::FR => 'Français',
            self::EN => 'English',
        };
    }

    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
