<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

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
}
