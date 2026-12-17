<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use PHPUnit\Framework\Attributes\Group;

/** <x-field>: label, required star, hint and validation message around the input in its slot. */
class FieldTest extends ComponentTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->shareErrors();
    }

    public function test_the_label_points_at_the_field_name(): void
    {
        $html = $this->render('<x-field name="title" label="Title"><input id="title" name="title"></x-field>');

        $this->assertStringContainsString('<label for="title" class="label">Title', $html);
        $this->assertStringContainsString('<input id="title" name="title">', $html);
    }

    public function test_without_a_label_no_label_element_is_printed(): void
    {
        $this->assertStringNotContainsString('<label', $this->render('<x-field name="title"><input id="title"></x-field>'));
    }

    public function test_the_required_star_is_optional(): void
    {
        $this->assertStringContainsString('text-red-600">*', $this->render('<x-field name="a" label="A" :required="true"><input></x-field>'));
        $this->assertStringNotContainsString('*', $this->render('<x-field name="a" label="A"><input></x-field>'));
    }

    public function test_the_hint_shows_when_there_is_no_error(): void
    {
        $html = $this->render('<x-field name="a" label="A" hint="Use letters"><input></x-field>');

        $this->assertStringContainsString('Use letters', $html);
    }

    public function test_an_error_replaces_the_hint(): void
    {
        $this->shareErrors(['a' => 'A is required']);

        $html = $this->render('<x-field name="a" label="A" hint="Use letters"><input></x-field>');

        $this->assertStringContainsString('A is required', $html);
        $this->assertStringNotContainsString('Use letters', $html);
    }

    public function test_an_error_of_another_field_does_not_show(): void
    {
        $this->shareErrors(['b' => 'B is required']);

        $this->assertStringNotContainsString('B is required', $this->render('<x-field name="a" label="A"><input></x-field>'));
    }

    public function test_extra_attributes_land_on_the_wrapper(): void
    {
        $this->assertStringContainsString('<div class="md:col-span-2"', $this->render('<x-field name="a" class="md:col-span-2"><input></x-field>'));
    }

    #[Group('after-change')]
    public function test_an_array_field_name_gets_a_stable_id(): void
    {
        $html = $this->render('<x-field name="tags[]" label="Tags"><input id="tags"></x-field>');

        $this->assertStringContainsString('for="tags"', $html);
        $this->assertStringNotContainsString('for="tags[]"', $html);
    }

    #[Group('after-change')]
    public function test_a_nested_field_name_becomes_one_word_id(): void
    {
        $this->assertStringContainsString('for="address_city"', $this->render('<x-field name="address[city]" label="City"><input></x-field>'));
    }

    #[Group('after-change')]
    public function test_an_explicit_input_id_wins(): void
    {
        $html = $this->render('<x-field name="tags[]" input-id="tag-picker" label="Tags" hint="Pick some"><input id="tag-picker"></x-field>');

        $this->assertStringContainsString('for="tag-picker"', $html);
        $this->assertStringContainsString('id="tag-picker-hint"', $html);
    }

    #[Group('after-change')]
    public function test_errors_of_an_array_field_are_found_under_the_plain_name(): void
    {
        $this->shareErrors(['tags' => 'Pick at least one tag']);

        $html = $this->render('<x-field name="tags[]" label="Tags"><input></x-field>');

        $this->assertStringContainsString('Pick at least one tag', $html);
        $this->assertStringContainsString('id="tags-error"', $html);
    }
}
