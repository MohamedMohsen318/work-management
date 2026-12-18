<?php

declare(strict_types=1);

namespace App\Services\Reports;

/**
 * Turns a number of seconds into a short, localized, human readable duration
 * ("4 hours", "1 day", "12 hours 15 minutes"). At most two units are shown.
 */
final class DurationFormatter
{
    private const UNITS = ['day' => 86400, 'hour' => 3600, 'minute' => 60];

    public static function humanize(int $seconds): string
    {
        if ($seconds < 60) {
            return __('time.less_than_minute');
        }

        $parts = [];

        foreach (self::UNITS as $unit => $size) {
            $value = intdiv($seconds, $size);
            $seconds -= $value * $size;

            if ($value > 0) {
                $parts[] = trans_choice('time.'.$unit, $value, ['count' => $value]);
            }

            if (count($parts) === 2) {
                break;
            }
        }

        $glue = trim((string) __('time.and'));

        return implode($glue === '' ? ' ' : ' '.$glue.' ', $parts);
    }
}
