<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use PHPUnit\Framework\Attributes\Group;

/** <x-avatar>: the one initials circle. */
#[Group('after-change')]
class AvatarTest extends ComponentTestCase
{
    public function test_it_prints_initials_and_the_name_as_title(): void
    {
        $html = $this->render('<x-avatar :user="$u" />', ['u' => $this->person(1, 'Mona Ali')]);

        $this->assertStringContainsString('>MA</span>', $html);
        $this->assertStringContainsString('title="Mona Ali"', $html);
        $this->assertStringContainsString('rounded-full', $html);
    }

    public function test_sizes_map_to_their_classes_and_unknown_sizes_use_the_default(): void
    {
        $this->assertStringContainsString('w-6 h-6 text-[9px]', $this->render('<x-avatar :user="$u" size="xs" />', ['u' => $this->person(1, 'A B')]));
        $this->assertStringContainsString('w-14 h-14 text-lg', $this->render('<x-avatar :user="$u" size="xl" />', ['u' => $this->person(1, 'A B')]));
        $this->assertStringContainsString('w-8 h-8 text-xs', $this->render('<x-avatar :user="$u" size="huge" />', ['u' => $this->person(1, 'A B')]));
    }

    public function test_tones(): void
    {
        $u = $this->person(2, 'A B');

        $this->assertStringContainsString('bg-lime-soft text-brand-900', $this->render('<x-avatar :user="$u" />', ['u' => $u]));
        $this->assertStringContainsString('bg-brand-900 text-white', $this->render('<x-avatar :user="$u" tone="brand" />', ['u' => $u]));
        $this->assertStringContainsString('bg-indigo-100 text-indigo-800', $this->render('<x-avatar :user="$u" tone="auto" />', ['u' => $u]));
    }

    public function test_without_a_user_it_is_an_empty_circle(): void
    {
        $html = $this->render('<x-avatar />');

        $this->assertStringContainsString('rounded-full', $html);
        $this->assertStringNotContainsString('title=', $html);
    }

    public function test_extra_classes_are_merged(): void
    {
        $this->assertStringContainsString('border-2 border-white', $this->render('<x-avatar class="border-2 border-white" />'));
    }
}
