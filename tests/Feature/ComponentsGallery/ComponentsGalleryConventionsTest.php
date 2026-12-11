<?php

declare(strict_types=1);

namespace Tests\Feature\ComponentsGallery;

use App\Support\ComponentsGallery\Catalog;
use App\Support\ComponentsGallery\Gallery;
use App\Support\ComponentsGallery\Samples;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** Rules of the feature: coverage of every component, texts only in lang, no unescaped output, no comments, no queries. */
class ComponentsGalleryConventionsTest extends TestCase
{
    use RefreshDatabase;

    /** @return list<string> */
    private function galleryFiles(): array
    {
        return array_merge(
            glob(resource_path('views/components-gallery/*.blade.php')) ?: [],
            glob(app_path('Support/ComponentsGallery/*.php')) ?: [],
            [app_path('Http/Controllers/ComponentsGalleryController.php'), base_path('routes/components.php')],
        );
    }

    /** @return array<string, mixed> */
    private function context(): array
    {
        return Gallery::context(Request::create('/components'));
    }

    /** @return list<string> */
    private function flatKeys(array $lines, string $prefix = ''): array
    {
        $keys = [];

        foreach ($lines as $key => $value) {
            if (is_array($value) && ! array_is_list($value)) {
                $keys = array_merge($keys, $this->flatKeys($value, $prefix.$key.'.'));
            } else {
                $keys[] = $prefix.$key;
            }
        }

        return $keys;
    }

    public function test_the_catalog_covers_exactly_the_component_files(): void
    {
        $files = array_map(fn (string $f): string => basename($f, '.blade.php'), glob(resource_path('views/components/*.blade.php')) ?: []);
        $keys = Catalog::KEYS;
        sort($files);
        sort($keys);

        $this->assertSame($files, $keys, 'A component was added or removed: update App\Support\ComponentsGallery\Catalog.');
        $this->assertCount(16, $keys);
    }

    public function test_english_and_arabic_have_the_same_keys_and_no_empty_text(): void
    {
        $en = require base_path('lang/en/components_gallery.php');
        $ar = require base_path('lang/ar/components_gallery.php');

        $this->assertSame($this->flatKeys($en), $this->flatKeys($ar));

        foreach ([$en, $ar] as $lines) {
            array_walk_recursive($lines, fn ($text, $key) => $this->assertNotSame('', trim((string) $text), "empty text: $key"));
        }
    }

    public function test_sample_texts_are_safe_inside_code_snippets(): void
    {
        foreach (['en', 'ar'] as $locale) {
            $sample = (require base_path("lang/$locale/components_gallery.php"))['sample'];

            foreach ($sample as $key => $text) {
                $this->assertSame(0, preg_match('/[<>"\'&@{}]/u', $text), "[$locale] sample.$key has a character that breaks a snippet");
            }
        }
    }

    public function test_every_lang_key_used_in_the_code_exists_in_both_languages(): void
    {
        $lines = [];

        foreach (['en', 'ar'] as $locale) {
            $lines[$locale] = $this->flatKeys(require base_path("lang/$locale/components_gallery.php"));
        }

        foreach ($this->galleryFiles() as $file) {
            preg_match_all("/__\('components_gallery\.([a-z0-9_.\-]+)'/", File::get($file), $found);

            foreach ($found[1] as $key) {
                if (str_ends_with($key, '.') || str_ends_with($key, '_')) {
                    continue;
                }

                foreach (['en', 'ar'] as $locale) {
                    $this->assertContains($key, $lines[$locale], basename($file)." uses components_gallery.$key which is missing in $locale");
                }
            }
        }
    }

    public function test_the_feature_never_uses_unescaped_output_or_the_sanitiser_directly(): void
    {
        foreach ($this->galleryFiles() as $file) {
            $code = File::get($file);

            $this->assertStringNotContainsString('{!!', $code, basename($file));
            $this->assertStringNotContainsString('RichText::render(', $code, basename($file));
        }
    }

    public function test_the_gallery_views_contain_no_comments_at_all(): void
    {
        foreach (glob(resource_path('views/components-gallery/*.blade.php')) ?: [] as $file) {
            $code = File::get($file);

            $this->assertStringNotContainsString('{{--', $code, basename($file));
            $this->assertStringNotContainsString('<!--', $code, basename($file));
            $this->assertSame(0, preg_match('#/\*|(?<!:)//#', $code), basename($file).' has a script or style comment');
        }
    }

    public function test_every_snippet_compiles_to_valid_php(): void
    {
        $context = $this->context();
        $expected = 0;

        foreach (Catalog::KEYS as $key) {
            $section = Catalog::section($key, $context);
            $expected += 2 + count($section['data']); // the usage sample, the empty state, every data demo
        }

        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);

            $codes = Gallery::allCode($context);
            $this->assertCount($expected, $codes, "[$locale] a snippet is missing from the list that gets compiled");

            foreach ($codes as $i => $code) {
                $compiled = Blade::compileString($code);

                $this->assertNotSame('', trim($compiled), "[$locale] snippet #$i compiled to nothing");
                $this->assertStringNotContainsString('<x-', $compiled, "[$locale] snippet #$i left a component tag uncompiled:\n$code");
                $this->assertDoesNotMatchRegularExpression('/@(?:if|elseif|else|endif|foreach|endforeach|forelse|empty|endforelse|php|endphp)\b/', $compiled, "[$locale] snippet #$i left a directive uncompiled:\n$code");

                if (str_contains($code, '<x-')) {
                    $this->assertStringContainsString('<?php', $compiled, "[$locale] snippet #$i has a component tag but no compiled PHP:\n$code");
                }

                try {
                    $tokens = token_get_all($compiled, TOKEN_PARSE);
                } catch (\ParseError $e) {
                    $this->fail("[$locale] snippet #$i does not compile: ".$e->getMessage()."\n".$code);
                }

                $this->assertNotEmpty($tokens, "[$locale] snippet #$i produced no PHP tokens");
            }
        }
    }

    public function test_all_sections_render_in_both_languages_without_touching_the_database(): void
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $sections = Gallery::sections($this->context());

            $this->assertSame(Catalog::KEYS, array_column($sections, 'key'));

            foreach ($sections as $section) {
                $this->assertStringContainsString('<x-'.$section['key'], $section['usage']);
                $this->assertNotSame([], $section['props']);
                $this->assertGreaterThanOrEqual(2, count($section['data']), $section['key']);

                $everything = [$section['title'], $section['summary'], $section['usage'], ...$section['props']];

                foreach ([$section['empty'], ...$section['data']] as $demo) {
                    $everything = [...$everything, $demo['title'], (string) $demo['note'], $demo['code'], (string) $demo['html']];
                }

                foreach ($everything as $text) {
                    $this->assertStringNotContainsString('components_gallery.', $text, "[$locale] {$section['key']} leaks a key");
                    $this->assertStringNotContainsString('{t:', $text, "[$locale] {$section['key']} has an unreplaced token");
                }

                foreach ($section['data'] as $demo) {
                    $this->assertNotSame('', trim((string) $demo['html']), "[$locale] {$demo['id']} rendered nothing");
                }
            }
        }

        $this->assertSame([], DB::getQueryLog(), 'The gallery must run on in-memory samples only.');
    }

    public function test_samples_are_unsaved_models_with_usable_data(): void
    {
        $this->assertCount(6, Samples::users());
        $this->assertSame('MA', Samples::users()[0]->initials);
        $this->assertCount(4, Samples::edgeUsers());
        $this->assertCount(6, Samples::logs());
        $this->assertFalse(Samples::users()[0]->exists);
        $this->assertSame(array_keys(Samples::userOptions()), range(1, 6));
    }
}
