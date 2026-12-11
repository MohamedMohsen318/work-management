<?php

declare(strict_types=1);

namespace App\Support\ComponentsGallery;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\HtmlString;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

/**
 * Turns the Catalog into what the page prints.
 *
 * Every demo is rendered from the SAME string that is shown as its code, so the code on screen can never drift from
 * the picture next to it. The rendered markup is returned as an HtmlString and printed with the normal escaped echo.
 */
final class Gallery
{
    /** Session keys the flash component reads; they are swapped out while a demo renders and put back afterwards. */
    private const FLASH_KEYS = ['success', 'status', 'error'];

    /** @return array<string, mixed> request-dependent values the demos need */
    public static function context(Request $request): array
    {
        return [
            'action' => url()->current().'#c-filter-select',
            'priority' => self::queryString($request, 'demo_priority'),
            'status' => self::queryString($request, 'demo_status'),
            'reopen' => $request->query('modal') === 'reopen',
            'reopenUrl' => url()->current().'?modal=reopen#c-modal',
        ];
    }

    /**
     * @param  array<string, mixed>  $context
     * @return list<array<string, mixed>> one entry per component, demos already rendered
     */
    public static function sections(array $context): array
    {
        $sections = [];

        foreach (Catalog::KEYS as $key) {
            $section = Catalog::section($key, $context);
            $base = 'components_gallery.sections.'.$key;

            $sections[] = [
                'key' => $key,
                'title' => __($base.'.title'),
                'summary' => __($base.'.summary'),
                'props' => array_values((array) Lang::get($base.'.props')),
                'usage' => $section['usage'],
                'empty' => self::render($section['empty']),
                'data' => array_map(self::render(...), $section['data']),
            ];
        }

        return $sections;
    }

    /**
     * @param  array<string, mixed>  $demo
     * @return array<string, mixed> the demo plus 'html' (the rendered markup)
     */
    public static function render(array $demo): array
    {
        $demo['html'] = self::withErrors((array) $demo['errors'], fn (): HtmlString => self::withSession((array) $demo['session'], fn (): HtmlString => new HtmlString(
            Blade::render($demo['code'], (array) $demo['vars'], deleteCachedView: true),
        )));

        return $demo;
    }

    /** Every code string the page shows, for tests that must compile all of it. @return list<string> */
    public static function allCode(array $context): array
    {
        $codes = [];

        foreach (Catalog::KEYS as $key) {
            $section = Catalog::section($key, $context);
            $codes[] = $section['usage'];
            $codes[] = $section['empty']['code'];

            foreach ($section['data'] as $demo) {
                $codes[] = $demo['code'];
            }
        }

        return $codes;
    }

    /** @param array<string, string> $messages field => message, shown to the components as validation errors */
    private static function withErrors(array $messages, \Closure $callback): HtmlString
    {
        $views = view();
        $previous = $views->shared('errors');
        $bag = new ViewErrorBag;
        $bag->put('default', new MessageBag(array_map(static fn (string $m): array => [$m], $messages)));
        $views->share('errors', $bag);

        try {
            return $callback();
        } finally {
            $views->share('errors', $previous ?? new ViewErrorBag);
        }
    }

    /**
     * Runs the callback with exactly the given flash keys in the session (and none of the others), then restores the
     * session untouched, including the framework's own bookkeeping for the real flash message of the page.
     *
     * @param  array<string, string>  $flash
     */
    private static function withSession(array $flash, \Closure $callback): HtmlString
    {
        $store = session();
        $before = $store->all();
        $clean = array_diff_key($before, array_flip(self::FLASH_KEYS));

        $store->replace($clean + $flash);

        try {
            return $callback();
        } finally {
            $store->replace($before);
        }
    }

    private static function queryString(Request $request, string $key): ?string
    {
        $value = $request->query($key);

        return is_string($value) && $value !== '' ? $value : null;
    }
}
