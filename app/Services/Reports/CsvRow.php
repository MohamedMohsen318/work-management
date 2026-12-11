<?php

declare(strict_types=1);

namespace App\Services\Reports;

/** Writes one CSV row that a spreadsheet will not execute (security finding S-04). */
final class CsvRow
{
    /**
     * @param  resource  $stream
     * @param  list<string|int|float|null>  $cells
     */
    public static function write($stream, array $cells): void
    {
        $cells = array_map(self::cell(...), $cells);

        // fputcsv's default escape leaves the quote in \" undoubled, so Excel ends the cell there and reads the rest
        // as new cells, formulas included. Only such rows are written the standard way; all others stay as before.
        $breaksOut = array_filter($cells, fn (mixed $c): bool => str_contains((string) $c, '\\"')) !== [];

        fputcsv($stream, $cells, ',', '"', $breaksOut ? '' : '\\');
    }

    /** A leading quote makes the spreadsheet treat the cell as text. */
    private static function cell(string|int|float|null $value): string|int|float|null
    {
        return is_string($value) && preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
