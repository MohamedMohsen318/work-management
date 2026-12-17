<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use PHPUnit\Framework\Attributes\Group;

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

    #[Group('after-change')]
    public function test_each_context_has_one_shape(): void
    {
        $block = $this->render('<x-empty-state />');
        $row = $this->render('<table><tbody><x-empty-state.row :colspan="3" /></tbody></table>');

        $this->assertStringContainsString('data-empty-state="block"', $block);
        $this->assertStringNotContainsString('<tr', $block);
        $this->assertStringContainsString('data-empty-state="row"', $row);
        $this->assertStringContainsString('colspan="3"', $row);
    }

    #[Group('after-change')]
    public function test_the_colspan_form_and_the_row_component_print_the_same_markup(): void
    {
        $old = $this->render('<table><tbody><x-empty-state :colspan="5" text="Nope" /></tbody></table>');
        $new = $this->render('<table><tbody><x-empty-state.row :colspan="5" text="Nope" /></tbody></table>');

        $this->assertSame($this->normalised($old), $this->normalised($new));
    }

    #[Group('after-change')]
    public function test_inside_a_list_the_block_form_goes_in_a_list_item(): void
    {
        $html = $this->render('<ul>@forelse ($items as $i)<li>{{ $i }}</li>@empty<li><x-empty-state /></li>@endforelse</ul>', ['items' => []]);

        $this->assertMatchesRegularExpression('#<ul>\s*<li>\s*<div [^>]*data-empty-state="block"[^>]*>Nothing to show here yet\.</div>\s*</li>\s*</ul>#', $html);

        $filled = $this->render('<ul>@forelse ($items as $i)<li>{{ $i }}</li>@empty<li><x-empty-state /></li>@endforelse</ul>', ['items' => ['A']]);
        $this->assertStringNotContainsString('data-empty-state', $filled);
    }
}
