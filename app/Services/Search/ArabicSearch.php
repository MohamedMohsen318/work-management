<?php

declare(strict_types=1);

namespace App\Services\Search;

/** Normalize only the comparison, never the displayed or unique name. */
final class ArabicSearch
{
    private const LETTERS = ['آ' => 'ا', 'أ' => 'ا', 'إ' => 'ا', 'ى' => 'ي', 'ة' => 'ه'];

    private const SPACES = "[[:space:]\u{00A0}\u{1680}\u{2000}-\u{200A}\u{2028}\u{2029}\u{202F}\u{205F}\u{3000}]+";

    // Tatweel, combining marks, tashkeel, and Quranic combining marks. No PCRE-only syntax.
    private const MARKS = "[\u{0610}-\u{061A}\u{0640}\u{064B}-\u{065F}\u{0670}\u{06D6}-\u{06DC}\u{06DF}-\u{06E4}\u{06E7}-\u{06E8}\u{06EA}-\u{06ED}]";

    public static function hasArabic(string $text): bool
    {
        return preg_match('/\p{Arabic}/u', $text) === 1;
    }

    /**
     * A SELECT expression, built only from trusted SQL fragments. Pass user input through a binding, not $sql.
     */
    public static function comparable(string $sql): string
    {
        foreach (self::LETTERS as $from => $to) {
            $sql = "REPLACE({$sql}, '{$from}', '{$to}')";
        }

        $normalized = "TRIM(REGEXP_REPLACE(REGEXP_REPLACE({$sql}, '".self::MARKS."', ''), '".self::SPACES."', ' '))";

        // MySQL 8.0.16 ICU returns UTF-16 here; the column and the bound term must both return utf8mb4.
        return "CONVERT({$normalized} USING utf8mb4)";
    }
}
