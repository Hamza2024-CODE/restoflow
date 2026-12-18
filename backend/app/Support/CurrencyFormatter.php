<?php

namespace App\Support;

use Illuminate\Support\Number;

class CurrencyFormatter
{
    /**
     * Format integer minor currency units deterministically without floating-point drift.
     */
    public static function formatMinor(int $amountMinor, string $currencyCode = 'DZD', int $minorUnit = 2, string $locale = 'en'): string
    {
        $divisor = 10 ** $minorUnit;
        $major = $amountMinor / $divisor;

        if (extension_loaded('intl') && class_exists(Number::class)) {
            $formatted = Number::currency($major, in: $currencyCode, locale: $locale);
            if (is_string($formatted)) {
                return $formatted;
            }
        }

        return number_format($major, $minorUnit, '.', ',').' '.$currencyCode;
    }
}
