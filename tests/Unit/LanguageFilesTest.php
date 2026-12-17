<?php

declare(strict_types=1);

namespace Tests\Unit;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** The two language packs must never drift apart, and every translation key used in code must exist. */
class LanguageFilesTest extends TestCase
{
    /** @return array<string, string> flattened dotted keys => value */
    private function flatten(string $locale, string $file): array
    {
        return Arr::dot(require lang_path("$locale/$file.php"));
    }

    public function test_english_and_arabic_have_identical_keys_for_the_files_we_own(): void
    {
        foreach (['enums', 'ui', 'activity', 'requests', 'exceptions', 'notifications', 'mail', 'errors', 'time', 'sprints', 'clusters'] as $file) {
            $en = array_keys($this->flatten('en', $file));
            $ar = array_keys($this->flatten('ar', $file));

            $this->assertSame([], array_values(array_diff($en, $ar)), "$file.php: keys missing in Arabic");
            $this->assertSame([], array_values(array_diff($ar, $en)), "$file.php: keys missing in English");
        }
    }

    public function test_arabic_framework_files_never_define_unknown_keys(): void
    {
        foreach (['validation', 'auth', 'passwords', 'pagination'] as $file) {
            $en = array_keys($this->flatten('en', $file));
            $unknown = array_diff(array_keys($this->flatten('ar', $file)), $en);

            $this->assertSame([], array_values($unknown), "ar/$file.php defines keys that English does not have");
        }
    }

    public function test_every_literal_translation_key_used_by_views_and_code_exists(): void
    {
        $missing = [];

        $files = array_merge(File::allFiles(resource_path('views')), File::allFiles(app_path()));

        foreach ($files as $file) {
            if (! preg_match_all("/(?:__|trans_choice)\(\s*'((?:ui|activity|enums|errors|mail|exceptions|notifications|time|sprints|requests)\.[A-Za-z0-9_.]+)'/", $file->getContents(), $matches)) {
                continue;
            }

            foreach (array_unique($matches[1]) as $key) {
                if (str_ends_with($key, '.')) {
                    continue; // dynamic key, completed at runtime (e.g. 'ui.common.'.$type)
                }

                foreach (['en', 'ar'] as $locale) {
                    if (! app('translator')->has($key, $locale, false)) {
                        $missing[] = "$locale:$key (".$file->getRelativePathname().')';
                    }
                }
            }
        }

        $this->assertSame([], $missing, "Missing translations:\n".implode("\n", $missing));
    }

    public function test_arabic_validation_messages_keep_all_placeholders(): void
    {
        foreach (['required', 'email', 'unique', 'confirmed'] as $rule) {
            $this->assertStringContainsString(':attribute', require_once_value(lang_path('ar/validation.php'), $rule));
        }
    }
}

function require_once_value(string $file, string $key): string
{
    return (string) (require $file)[$key];
}
