<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

/** <x-empty-state>: the "nothing here yet" message, as a block or as a table row. */
class EmptyStateTest extends ComponentTestCase
{
    public function test_the_default_text_comes_from_the_language_file(): void
    {
        $html = $this->render('<x-empty-state />');

        $this->assertStringContainsString('>Nothing to show here yet.</div>', $html);
    }

    public function test_a_custom_text_replaces_it_and_is_escaped(): void
    {
        $html = $this->render('<x-empty-state text="No <i>tickets</i>" />');

        $this->assertStringContainsString('No &lt;i&gt;tickets&lt;/i&gt;', $html);
        $this->assertStringNotContainsString('Nothing to show', $html);
    }

    public function test_the_arabic_default_is_used_in_arabic(): void
    {
        app()->setLocale('ar');

        $this->assertStringContainsString(__('ui.common.no_results'), $this->render('<x-empty-state />'));
        $this->assertStringNotContainsString('Nothing to show', $this->render('<x-empty-state />'));
    }

    public function test_colspan_gives_a_full_width_table_row(): void
    {
        $html = $this->render('<table><tbody><x-empty-state :colspan="4" /></tbody></table>');

        $this->assertStringContainsString('<tr', $html);
        $this->assertStringContainsString('colspan="4"', $html);
        $this->assertStringContainsString('Nothing to show here yet.', $html);
        $this->assertStringNotContainsString('<div', $html);
    }

    public function test_colspan_keeps_a_custom_text(): void
    {
        $this->assertStringContainsString('Nothing assigned', $this->render('<table><tbody><x-empty-state :colspan="2" text="Nothing assigned" /></tbody></table>'));
    }
}
