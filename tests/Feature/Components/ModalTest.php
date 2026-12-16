<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

/** <x-modal>: a dialog opened by an event that carries its name. */
class ModalTest extends ComponentTestCase
{
    public function test_it_prints_the_title_and_the_slot(): void
    {
        $html = $this->render('<x-modal name="edit" title="Edit title"><p>Body text</p></x-modal>');

        $this->assertStringContainsString('>Edit title</h2>', $html);
        $this->assertStringContainsString('<p>Body text</p>', $html);
        $this->assertStringContainsString('role="dialog"', $html);
        $this->assertStringContainsString('aria-modal="true"', $html);
    }

    public function test_it_starts_closed_unless_open_is_true(): void
    {
        $this->assertStringContainsString('x-data="{ show: false }"', $this->render('<x-modal name="m" title="T" />'));
        $this->assertStringContainsString('x-data="{ show: true }"', $this->render('<x-modal name="m" title="T" :open="true" />'));
    }

    public function test_it_listens_for_its_own_name_and_closes_on_escape(): void
    {
        $html = html_entity_decode($this->render('<x-modal name="edit-title" title="T" />'));

        $this->assertStringContainsString('x-on:open-modal.window="if ($event.detail ===', $html);
        $this->assertStringContainsString('edit-title', $html);
        $this->assertStringContainsString('x-on:keydown.escape.window="show = false"', $html);
    }

    public function test_the_width_class_is_configurable(): void
    {
        $this->assertStringContainsString('max-w-lg', $this->render('<x-modal name="m" title="T" />'));
        $this->assertStringContainsString('max-w-3xl', $this->render('<x-modal name="m" title="T" max-width="max-w-3xl" />'));
    }

    public function test_the_title_is_escaped(): void
    {
        $this->assertStringNotContainsString('<i>x</i>', $this->render('<x-modal name="m" :title="$t" />', ['t' => '<i>x</i>']));
    }
}
