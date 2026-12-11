<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Support\Arr;
use Tests\TestCase;

/** The sprint_examples language file is new, so the fixed list in LanguageFilesTest does not cover it. */
class SprintExamplesLanguageTest extends TestCase
{
    public function test_english_and_arabic_have_identical_keys(): void
    {
        $en = array_keys(Arr::dot(require lang_path('en/sprint_examples.php')));
        $ar = array_keys(Arr::dot(require lang_path('ar/sprint_examples.php')));

        $this->assertSame([], array_values(array_diff($en, $ar)), 'keys missing in Arabic');
        $this->assertSame([], array_values(array_diff($ar, $en)), 'keys missing in English');
    }

    public function test_both_languages_use_the_same_placeholders(): void
    {
        $en = Arr::dot(require lang_path('en/sprint_examples.php'));
        $ar = Arr::dot(require lang_path('ar/sprint_examples.php'));

        foreach ($en as $key => $text) {
            preg_match_all('/:[a-z_]+/', (string) $text, $enTokens);
            preg_match_all('/:[a-z_]+/', (string) ($ar[$key] ?? ''), $arTokens);
            sort($enTokens[0]);
            sort($arTokens[0]);

            $this->assertSame($enTokens[0], $arTokens[0], "placeholders differ for $key");
        }
    }
}
