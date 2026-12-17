<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use PHPUnit\Framework\Attributes\Group;

/** <x-rich-styles>: the rules that style rich text and the editor. They must exist exactly once on a page. */
class RichStylesTest extends ComponentTestCase
{
    private const RULE = '.rich-text ul';

    public function test_the_rules_are_defined_exactly_once_however_often_the_tag_is_used(): void
    {
        $inline = $this->render('<x-rich-styles /><x-rich-styles /><x-rich-text :value="null" /><x-rich-editor name="d" />');
        $stylesheet = file_get_contents(resource_path('css/app.css'));

        $this->assertSame(1, substr_count($inline, self::RULE) + substr_count($stylesheet, self::RULE));
    }

    public function test_the_tag_keeps_working_wherever_it_is_still_written(): void
    {
        $this->assertIsString($this->render('<x-rich-styles />'));
    }

    #[Group('after-change')]
    public function test_the_stylesheet_carries_every_rule_and_the_component_prints_nothing(): void
    {
        $stylesheet = file_get_contents(resource_path('css/app.css'));

        foreach (['.rich-text', '.rich-content', '.rich-editor', '.rich-toolbar', '.rich-sep', '.rich-editor--error', '[data-cmd="bold"]'] as $selector) {
            $this->assertStringContainsString($selector, $stylesheet, $selector);
        }

        $this->assertSame('', trim($this->render('<x-rich-styles />')));
        $this->assertStringNotContainsString('<style', $this->render('<x-rich-text :value="null" /><x-rich-editor name="d" />'));
    }

    #[Group('after-change')]
    public function test_the_colours_are_the_ones_it_always_had(): void
    {
        $stylesheet = file_get_contents(resource_path('css/app.css'));

        foreach (['#d1d5db', '#4b5563', '#f3f4f6', '#14783f', '#b6f03c', '#ef4444'] as $colour) {
            $this->assertStringContainsString($colour, $stylesheet, $colour);
        }
    }
}
