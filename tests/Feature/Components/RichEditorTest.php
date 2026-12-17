<?php

declare(strict_types=1);

namespace Tests\Feature\Components;

use PHPUnit\Framework\Attributes\Group;

/** <x-rich-editor>: a textarea that TipTap upgrades, with its toolbar rendered by the server. */
class RichEditorTest extends ComponentTestCase
{
    public function test_it_is_a_plain_textarea_named_after_the_prop(): void
    {
        $html = $this->render('<x-rich-editor name="description" />');

        $this->assertStringContainsString('<textarea id="description" name="description" rows="8" class="input" data-field>', $html);
        $this->assertStringContainsString('data-rich-editor', $html);
    }

    public function test_rows_and_label_are_configurable(): void
    {
        $html = $this->render('<x-rich-editor name="d" :rows="3" label="Notes" />');

        $this->assertStringContainsString('rows="3"', $html);
        $this->assertStringContainsString('data-label="Notes"', $html);
    }

    public function test_the_default_label_is_the_description_word(): void
    {
        $this->assertStringContainsString('data-label="'.__('ui.common.description').'"', $this->render('<x-rich-editor name="d" />'));
    }

    public function test_the_stored_html_is_cleaned_and_escaped_inside_the_textarea(): void
    {
        $html = $this->render('<x-rich-editor name="d" :value="$v" />', ['v' => '<p>Hi <strong>x</strong></p><script>alert(1)</script>']);

        $this->assertStringContainsString('&lt;p&gt;Hi &lt;strong&gt;x&lt;/strong&gt;&lt;/p&gt;', $html);
        $this->assertStringNotContainsString('alert(1)', $html);
        $this->assertStringNotContainsString('<script', $html);
    }

    public function test_invalid_adds_the_error_class(): void
    {
        $this->assertMatchesRegularExpression('/<div data-rich-editor[^>]*rich-editor--error/', $this->render('<x-rich-editor name="d" :invalid="true" />'));
        $this->assertDoesNotMatchRegularExpression('/<div data-rich-editor[^>]*rich-editor--error/', $this->render('<x-rich-editor name="d" />'));
    }

    public function test_the_toolbar_has_every_command_the_script_knows(): void
    {
        $html = $this->render('<x-rich-editor name="d" />');

        foreach (['bold', 'italic', 'underline', 'strike', 'h2', 'h3', 'bulletList', 'orderedList', 'blockquote', 'code', 'codeBlock', 'link', 'unlink', 'undo', 'redo'] as $cmd) {
            $this->assertStringContainsString('data-cmd="'.$cmd.'"', $html, $cmd);
        }

        $this->assertSame(15, substr_count($html, '<button type="button" data-cmd='));
        $this->assertSame(5, substr_count($html, 'class="rich-sep"'));
    }

    public function test_toolbar_texts_come_from_the_language_files(): void
    {
        foreach (['en', 'ar'] as $locale) {
            app()->setLocale($locale);
            $html = $this->render('<x-rich-editor name="d" />');

            $this->assertStringContainsString('aria-label="'.__('editor.toolbar').'"', $html);
            $this->assertStringContainsString('aria-label="'.__('editor.bold').'"', $html);
            $this->assertStringContainsString('data-link-prompt="'.__('editor.link_prompt').'"', $html);
        }
    }

    #[Group('after-change')]
    public function test_the_toolbar_data_does_not_live_in_the_view(): void
    {
        $view = file_get_contents(resource_path('views/components/rich-editor.blade.php'));

        $this->assertStringNotContainsString('editor.bold', $view);
        $this->assertStringNotContainsString('RichText::render(', $view);
    }
}
