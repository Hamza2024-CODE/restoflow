<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * Deterministic integer minor-unit monetary arithmetic (zero floating-point operations).
 */
final class MoneyMath
{
    /**
     * Integer half-up rounding for positive or non-negative integer ratios: round(numerator / denominator).
     */
    public static function halfUpDiv(int $numerator, int $denominator): int
    {
        if ($denominator <= 0) {
            throw new InvalidArgumentException('Denominator must be strictly positive.');
        }

        $sign = $numerator < 0 ? -1 : 1;
        $absNum = abs($numerator);

        return $sign * intdiv(($absNum * 2) + $denominator, $denominator * 2);
    }

    /**
     * Computes basis-points (1/100th of 1%, i.e., / 10000) amount deterministically in integer space.
     */
    public static function bpsOf(int $amountMinor, int $bps): int
    {
        if ($bps <= 0 || $amountMinor <= 0) {
            return 0;
        }

        return self::halfUpDiv($amountMinor * $bps, 10000);
    }

    /**
     * Proportional split: round(partTotal * portionNumerator / wholeDenominator).
     */
    public static function prorate(int $totalMinor, int $partValue, int $wholeValue): int
    {
        if ($wholeValue <= 0 || $totalMinor <= 0 || $partValue <= 0) {
            return 0;
        }

        if ($partValue >= $wholeValue) {
            return $totalMinor;
        }

        return self::halfUpDiv($totalMinor * $partValue, $wholeValue);
    }
}
