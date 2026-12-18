<?php

declare(strict_types=1);

namespace App\Http\Components;

use App\Services\Content\RichText;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/** A textarea that TipTap upgrades. The stored value is cleaned here; the toolbar buttons are declared here. */
final class RichEditor extends Component
{
    /** Command, glyph, lang key; "|" is a separator. */
    private const BUTTONS = [
        ['bold', 'B', 'editor.bold'], ['italic', 'I', 'editor.italic'], ['underline', 'U', 'editor.underline'], ['strike', 'S', 'editor.strike'], '|',
        ['h2', 'H2', 'editor.heading2'], ['h3', 'H3', 'editor.heading3'], '|',
        ['bulletList', '•', 'editor.bullet_list'], ['orderedList', '1.', 'editor.numbered_list'], ['blockquote', '❝', 'editor.quote'], '|',
        ['code', '</>', 'editor.code'], ['codeBlock', '{ }', 'editor.code_block'], '|',
        ['link', '🔗', 'editor.link'], ['unlink', '⛓', 'editor.unlink'], '|',
        ['undo', '↶', 'editor.undo'], ['redo', '↷', 'editor.redo'],
    ];

    public int $rows;

    public function __construct(
        public string $name,
        public mixed $value = null,
        public bool $invalid = false,
        int|string $rows = 8,
        public ?string $label = null,
    ) {
        $this->rows = (int) $rows;
    }

    public function render(): View
    {
        return view('components.rich-editor', [
            'html' => RichText::render(is_string($this->value) ? $this->value : null),
            'buttons' => self::BUTTONS,
        ]);
    }
}
