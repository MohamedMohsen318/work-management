<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

/** <x-rich-text>: the one place a stored description is printed as HTML, after the allow-list ran. */
class RichTextTest extends ComponentTestCase
{
    public function test_allowed_formatting_survives(): void
    {
        $html = $this->render('<x-rich-text :value="$v" />', ['v' => '<p>Hello <strong>world</strong></p><ul><li>one</li></ul>']);

        $this->assertStringContainsString('<p>Hello <strong>world</strong></p>', $html);
        $this->assertStringContainsString('<ul><li>one</li></ul>', $html);
    }

    public function test_hostile_markup_is_removed(): void
    {
        $html = $this->render('<x-rich-text :value="$v" />', ['v' => '<p>ok</p><script>alert(1)</script><img src=x onerror=alert(1)><a href="javascript:alert(1)">bad</a><a href="https://ok.example">good</a>']);

        foreach (['<script', 'alert(1)', 'onerror', '<img', 'javascript:'] as $bad) {
            $this->assertStringNotContainsString($bad, $html, $bad);
        }

        $this->assertStringContainsString('href="https://ok.example"', $html);
    }

    public function test_old_plain_text_keeps_its_line_breaks(): void
    {
        $html = $this->render('<x-rich-text :value="$v" />', ['v' => "one\ntwo"]);

        $this->assertStringContainsString('<p>one<br>two</p>', $html);
    }

    public function test_nothing_prints_a_dash(): void
    {
        foreach ([null, '', '   ', '<p></p>'] as $value) {
            $this->assertStringContainsString('>—</div>', $this->render('<x-rich-text :value="$v" />', ['v' => $value]), var_export($value, true));
        }
    }

    public function test_a_custom_empty_text_is_escaped(): void
    {
        $html = $this->render('<x-rich-text :value="null" empty="No <b>text</b>" />');

        $this->assertStringContainsString('No &lt;b&gt;text&lt;/b&gt;', $html);
    }

    public function test_a_value_that_is_not_a_string_counts_as_empty(): void
    {
        $this->assertStringContainsString('>—</div>', $this->render('<x-rich-text :value="$v" />', ['v' => ['x']]));
    }

    public function test_classes_are_merged_with_the_component_class(): void
    {
        $html = $this->render('<x-rich-text :value="null" class="text-sm" />');

        $this->assertStringContainsString('class="rich-text text-sm"', $html);
    }
}
