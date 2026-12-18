<?php

declare(strict_types=1);

namespace App\Services\Reports;

final class Percent
{
    /** Safe percentage of $part in $total, rounded to $precision (0 when total is 0). */
    public static function of(int|float $part, int|float $total, int $precision = 1): float
    {
        return $total > 0 ? round($part / $total * 100, $precision) : 0.0;
    }

    /** Signed relative change between two values, e.g. "+6.8%" / "-12%". Null when there is no baseline. */
    public static function change(int|float $current, int|float $previous, int $precision = 1): ?string
    {
        if ($previous == 0) {
            return null;
        }

        $value = round(($current - $previous) / $previous * 100, $precision);
        $formatted = rtrim(rtrim(number_format(abs($value), $precision, '.', ''), '0'), '.');

        return ($value >= 0 ? '+' : '-').$formatted.'%';
    }
}
