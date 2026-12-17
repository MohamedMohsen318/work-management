<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use DOMDocument;
use PHPUnit\Framework\Attributes\Group;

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

    #[Group('after-change')]
    public function test_a_quote_in_the_name_cannot_break_the_event_handler(): void
    {
        $name = 'Bob\'s "quote"';
        $html = $this->render('<x-modal :name="$n" title="T" />', ['n' => $name]);

        $doc = new DOMDocument;
        libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8">'.$html);
        $dialog = $doc->getElementsByTagName('div')->item(0);

        $handler = $dialog->getAttribute('x-on:open-modal.window');

        $this->assertStringContainsString('\\u0027', $handler, 'the apostrophe travels as a JS escape');
        $this->assertStringNotContainsString("Bob's", $handler, 'the raw apostrophe would end the JS string');
        $this->assertStringNotContainsString('"quote"', $handler);
        $this->assertSame('true', $dialog->getAttribute('aria-modal'), 'the tag survived the quote');
        $this->assertSame($name, $dialog->getAttribute('data-modal'));
    }

    #[Group('after-change')]
    public function test_the_dialog_is_named_by_its_title_and_takes_focus(): void
    {
        $html = $this->render('<x-modal name="edit" title="Edit title" />');

        preg_match('/aria-labelledby="([^"]+)"/', $html, $m);

        $this->assertNotEmpty($m[1] ?? null);
        $this->assertStringContainsString('<h2 id="'.$m[1].'"', $html);
        $this->assertStringContainsString('x-ref="panel" tabindex="-1"', $html);
        $this->assertStringContainsString('$refs.panel.focus()', html_entity_decode($html));
    }

    #[Group('after-change')]
    public function test_two_modals_get_two_different_title_ids(): void
    {
        preg_match('/aria-labelledby="([^"]+)"/', $this->render('<x-modal name="one" title="T" />'), $a);
        preg_match('/aria-labelledby="([^"]+)"/', $this->render('<x-modal name="two" title="T" />'), $b);

        $this->assertNotSame($a[1], $b[1]);
    }

    #[Group('after-change')]
    public function test_the_close_button_is_labelled_in_the_current_language(): void
    {
        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $html = $this->render('<x-modal name="m" title="T" />');

            $this->assertStringContainsString('aria-label="'.__('ui.common.close').'"', $html);
        }

        $this->assertStringNotContainsString('aria-label="Close"', $html);
    }
}
