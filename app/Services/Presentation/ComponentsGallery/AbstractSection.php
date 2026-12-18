<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery;

use Illuminate\Support\Facades\Lang;

/**
 * What every section needs and none should repeat: building a Demo from its lang entry and replacing the short
 * {t:name} tokens inside a snippet with the matching line of lang/*\/components_gallery.php (sample.*).
 * Sample texts used as tokens must not contain  < > " ' & @ { }  (a test checks that).
 */
abstract class AbstractSection implements SectionDefinition
{
    /**
     * @param  array<string, mixed>  $vars
     * @param  array{errors?: array<string, string>, session?: array<string, string>, input?: ?string, prelude?: string}  $extra
     */
    protected function demo(string $id, string $code, array $vars = [], array $extra = []): Demo
    {
        $key = 'components_gallery.demos.'.$id;

        return new Demo(
            id: $id,
            title: __($key),
            note: Lang::has($key.'_note') ? __($key.'_note') : null,
            code: $this->tokens(trim($code)),
            prelude: $extra['prelude'] ?? null,
            vars: $vars,
            session: $extra['session'] ?? [],
            errors: $extra['errors'] ?? [],
            input: $extra['input'] ?? null,
        );
    }

    /** Replaces {t:name} with the sample text of the current language. */
    protected function tokens(string $code): string
    {
        return (string) preg_replace_callback(
            '/\{t:([a-z0-9_]+)\}/',
            static fn (array $m): string => __('components_gallery.sample.'.$m[1]),
            $code,
        );
    }
}
