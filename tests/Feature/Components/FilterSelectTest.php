<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use PHPUnit\Framework\Attributes\Group;

/** <x-filter-select>: a select that submits its form as soon as it changes. */
class FilterSelectTest extends ComponentTestCase
{
    private const OPTIONS = ['high' => 'High', 'low' => 'Low'];

    public function test_it_lists_the_options_after_an_all_option(): void
    {
        $html = $this->render('<x-filter-select name="priority" label="Priority" :options="$o" />', ['o' => self::OPTIONS]);

        $this->assertStringContainsString('<option value="">Priority: All</option>', $html);
        $this->assertMatchesRegularExpression('/<option value="high"\s*>High<\/option>/', $html);
        $this->assertMatchesRegularExpression('/<option value="low"\s*>Low<\/option>/', $html);
    }

    public function test_it_submits_the_parent_form_on_change(): void
    {
        $this->assertStringContainsString('onchange="this.form.submit()"', $this->render('<x-filter-select name="p" label="P" :options="[]" />'));
    }

    public function test_the_current_value_is_selected(): void
    {
        $html = $this->render('<x-filter-select name="priority" label="Priority" :options="$o" value="low" />', ['o' => self::OPTIONS]);

        $this->assertStringContainsString('<option value="low" selected>', $html);
        $this->assertStringNotContainsString('<option value="high" selected>', $html);
    }

    public function test_numbers_and_strings_compare_loosely_like_a_query_string(): void
    {
        $html = $this->render('<x-filter-select name="team" label="Team" :options="$o" :value="2" />', ['o' => [1 => 'One', 2 => 'Two']]);

        $this->assertStringContainsString('<option value="2" selected>', $html);
    }

    public function test_the_label_names_the_control_for_screen_readers(): void
    {
        $this->assertStringContainsString('aria-label="Priority"', $this->render('<x-filter-select name="p" label="Priority" :options="[]" />'));
    }

    public function test_option_texts_are_escaped(): void
    {
        $html = $this->render('<x-filter-select name="p" label="P" :options="$o" />', ['o' => ['x' => '<script>alert(1)</script>']]);

        $this->assertStringNotContainsString('<script>', $html);
    }

    #[Group('after-change')]
    public function test_the_empty_option_text_and_the_width_can_be_changed(): void
    {
        $html = $this->render('<x-filter-select name="type" label="Type" placeholder="All types" width="w-56" id="type" :options="[]" />');

        $this->assertStringContainsString('<option value="">All types</option>', $html);
        $this->assertStringContainsString('w-56', $html);
        $this->assertStringNotContainsString('w-auto', $html);
        $this->assertStringContainsString('id="type"', $html);
    }
}
