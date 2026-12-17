<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use PHPUnit\Framework\Attributes\Group;

/** <x-empty-state.row>: the table-row shape of the empty state. */
#[Group('after-change')]
class EmptyStateRowTest extends ComponentTestCase
{
    public function test_it_is_one_full_width_row(): void
    {
        $html = $this->render('<table><tbody><x-empty-state.row :colspan="6" /></tbody></table>');

        $this->assertSame(1, substr_count($html, '<tr'));
        $this->assertStringContainsString('colspan="6"', $html);
        $this->assertStringContainsString('Nothing to show here yet.', $html);
    }

    public function test_a_text_can_replace_the_default_and_is_escaped(): void
    {
        $html = $this->render('<table><tbody><x-empty-state.row text="No <b>rows</b>" /></tbody></table>');

        $this->assertStringContainsString('No &lt;b&gt;rows&lt;/b&gt;', $html);
        $this->assertStringContainsString('colspan="1"', $html);
    }
}
