<?php

declare(strict_types=1);

namespace App\Services\Reports;

final class CsvRow
{
    /**
     * @param  resource  $stream
     * @param  list<string|int|float|null>  $cells
     */
    public static function write($stream, array $cells): void
    {
        $cells = array_map(self::cell(...), $cells);

        $breaksOut = array_filter($cells, fn (mixed $c): bool => str_contains((string) $c, '\\"')) !== [];

        fputcsv($stream, $cells, ',', '"', $breaksOut ? '' : '\\');
    }

    private static function cell(string|int|float|null $value): string|int|float|null
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
