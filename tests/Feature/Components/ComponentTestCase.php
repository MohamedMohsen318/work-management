<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use App\Models\User;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/** Shared helpers of the per-component behaviour tests: render a Blade string, share validation errors, build in-memory users. */
abstract class ComponentTestCase extends TestCase
{
    /** @param array<string, mixed> $data */
    protected function render(string $blade, array $data = []): string
    {
        return Blade::render($blade, $data, deleteCachedView: true);
    }

    /** @param array<string, string> $messages field => message */
    protected function shareErrors(array $messages = []): void
    {
        $bag = new ViewErrorBag;
        $bag->put('default', new MessageBag(array_map(static fn (string $m): array => [$m], $messages)));
        view()->share('errors', $bag);
    }

    /** An unsaved user: the components only read id, name and initials. */
    protected function person(int $id, string $name): User
    {
        $user = new User;
        $user->forceFill(['id' => $id, 'name' => $name]);

        return $user;
    }

    /** The class attribute of the first element with the given tag, as a list of classes. @return list<string> */
    protected function classesOf(string $html, string $tag = 'span'): array
    {
        preg_match('/<'.$tag.'\b[^>]*\bclass="([^"]*)"/', $html, $m);

        return preg_split('/\s+/', trim($m[1] ?? '')) ?: [];
    }

    /** Collapses whitespace between tags so two renderings of the same markup compare equal. */
    protected function normalised(string $html): string
    {
        return trim((string) preg_replace('/>\s+</', '><', (string) preg_replace('/\s+/', ' ', $html)));
    }
}
