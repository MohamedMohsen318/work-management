<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use PHPUnit\Framework\Attributes\Group;

/** <x-multi-select>: chips picker that posts name[] hidden inputs. */
class MultiSelectTest extends ComponentTestCase
{
    private const OPTIONS = [1 => 'Mona', 2 => 'Sara', 3 => 'Omar'];

    public function test_it_posts_an_array_named_after_the_prop(): void
    {
        $this->assertStringContainsString('name="assignees[]"', $this->render('<x-multi-select name="assignees" :options="$o" />', ['o' => self::OPTIONS]));
    }

    public function test_the_options_and_the_selection_are_handed_to_alpine_as_json(): void
    {
        $html = $this->render('<x-multi-select name="a" :options="$o" :selected="[\'1\', 3]" />', ['o' => self::OPTIONS]);

        $this->assertStringContainsString("sel: JSON.parse('[1,3]')", $html);
        $this->assertStringContainsString('\u0022Mona\u0022', $html);
        $this->assertStringContainsString('\u0022Omar\u0022', $html);
    }

    public function test_option_names_cannot_break_out_of_the_attribute(): void
    {
        $html = $this->render('<x-multi-select name="a" :options="$o" />', ['o' => [1 => 'Bob"s <b>x</b>']]);

        $this->assertStringNotContainsString('<b>x</b>', $html);
        $this->assertStringNotContainsString('Bob"s', $html);
    }

    public function test_nothing_selected_shows_the_default_placeholder(): void
    {
        $this->assertStringContainsString('Select', $this->render('<x-multi-select name="a" :options="[]" />'));
    }

    public function test_a_custom_placeholder_replaces_the_default(): void
    {
        $html = $this->render('<x-multi-select name="a" :options="[]" placeholder="Pick people" />');

        $this->assertStringContainsString('Pick people', $html);
    }

    public function test_invalid_adds_the_error_border(): void
    {
        $this->assertStringContainsString('input-error', $this->render('<x-multi-select name="a" :options="[]" :invalid="true" />'));
        $this->assertStringNotContainsString('input-error', $this->render('<x-multi-select name="a" :options="[]" />'));
    }

    #[Group('after-change')]
    public function test_the_remove_button_is_labelled_in_the_current_language(): void
    {
        $this->assertStringContainsString('aria-label="Remove"', $this->render('<x-multi-select name="a" :options="[]" />'));

        app()->setLocale('ar');
        $html = $this->render('<x-multi-select name="a" :options="[]" />');

        $this->assertStringNotContainsString('aria-label="Remove"', $html);
        $this->assertStringContainsString('aria-label="'.__('ui.common.remove').'"', $html);
    }
}
