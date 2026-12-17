<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** The task_*.php language files belong to the tasks area, so the shared LanguageFilesTest does not look at them. */
class TaskAreaLanguageTest extends TestCase
{
    public function test_english_and_arabic_have_the_same_keys(): void
    {
        foreach (glob(lang_path('en/task_*.php')) ?: [] as $enFile) {
            $name = basename($enFile);
            $arFile = lang_path('ar/'.$name);
            $this->assertFileExists($arFile, "ar/$name is missing");

            $en = array_keys(Arr::dot(require $enFile));
            $ar = array_keys(Arr::dot(require $arFile));

            $this->assertSame([], array_values(array_diff($en, $ar)), "$name: keys missing in Arabic");
            $this->assertSame([], array_values(array_diff($ar, $en)), "$name: keys missing in English");
        }
    }

    public function test_every_literal_task_area_key_used_in_code_and_views_exists(): void
    {
        $missing = [];

        foreach ([app_path(), resource_path('views')] as $root) {
            foreach (File::allFiles($root) as $file) {
                if (! preg_match_all("/__\(\s*'(task_(?:area|planning|escalation|attachments)\.[A-Za-z0-9_.]+)'/", $file->getContents(), $matches)) {
                    continue;
                }

                foreach (array_unique($matches[1]) as $key) {
                    if (str_ends_with($key, '.')) {
                        continue; // dynamic key, completed at runtime (e.g. 'task_area.health.level.'.$level)
                    }

                    foreach (['en', 'ar'] as $locale) {
                        if (! app('translator')->has($key, $locale, false)) {
                            $missing[] = "$locale:$key (".$file->getRelativePathname().')';
                        }
                    }
                }
            }
        }

        $this->assertSame([], $missing, "Missing translations:\n".implode("\n", $missing));
    }
}
