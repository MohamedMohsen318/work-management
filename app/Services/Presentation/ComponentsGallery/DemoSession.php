<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery;

use Illuminate\Support\HtmlString;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

/**
 * The swap a demo needs while it renders: its own flash messages and its own validation errors. Both are put back
 * afterwards, so the real flash message of the page and the real error bag are never touched.
 */
final class DemoSession
{
    /** Session keys the flash component reads. */
    private const FLASH_KEYS = ['success', 'status', 'error'];

    /**
     * @param  array<string, string>  $errors  field => message
     * @param  array<string, string>  $flash  key => message
     * @param  \Closure(): HtmlString  $callback
     */
    public static function around(array $errors, array $flash, \Closure $callback): HtmlString
    {
        return self::withErrors($errors, fn (): HtmlString => self::withFlash($flash, $callback));
    }

    /** @param array<string, string> $messages */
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
    private static function withFlash(array $flash, \Closure $callback): HtmlString
    {
        $store = session();
        $before = $store->all();
        $clean = array_diff_key($before, array_flip(self::FLASH_KEYS));

        $store->flush();
        $store->put($clean + $flash);

        try {
            return $callback();
        } finally {
            $store->flush();
            $store->put($before);
        }
    }
}
