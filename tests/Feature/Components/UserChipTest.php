<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

/** <x-user-chip>: initials circle plus the name, or a dash when there is nobody. */
class UserChipTest extends ComponentTestCase
{
    public function test_it_shows_initials_and_name(): void
    {
        $html = $this->render('<x-user-chip :user="$u" />', ['u' => $this->person(3, 'Karim Fouad')]);

        $this->assertStringContainsString('>KF</span>', $html);
        $this->assertStringContainsString('Karim Fouad', $html);
    }

    public function test_the_name_is_escaped(): void
    {
        $html = $this->render('<x-user-chip :user="$u" />', ['u' => $this->person(3, '<b>Bad</b> Name')]);

        $this->assertStringNotContainsString('<b>Bad</b>', $html);
        $this->assertStringContainsString('&lt;b&gt;Bad&lt;/b&gt; Name', $html);
    }

    public function test_without_a_user_it_prints_a_dash(): void
    {
        $html = $this->render('<x-user-chip :user="null" />');

        $this->assertStringContainsString('—', $html);
        $this->assertStringNotContainsString('rounded-full', $html);
    }

    public function test_the_circle_keeps_its_small_lime_look(): void
    {
        $html = $this->render('<x-user-chip :user="$u" />', ['u' => $this->person(9, 'Zed Zed')]);

        foreach (['w-6', 'h-6', 'rounded-full', 'bg-lime-soft', 'text-brand-900', 'text-[9px]', 'font-bold'] as $class) {
            $this->assertStringContainsString($class, $html);
        }
    }
}
