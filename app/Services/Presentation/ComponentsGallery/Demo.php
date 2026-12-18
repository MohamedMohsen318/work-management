<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery;

use Illuminate\Support\HtmlString;

/**
 * One demo: a Blade string, the variables it needs and what the page fakes while it renders (flash messages,
 * validation errors). $html stays null until Gallery::render() returns a copy with the markup filled in.
 */
final readonly class Demo
{
    /**
     * @param  array<string, mixed>  $vars
     * @param  array<string, string>  $session  flash key => message
     * @param  array<string, string>  $errors  field => message
     */
    public function __construct(
        public string $id,
        public string $title,
        public ?string $note,
        public string $code,
        public ?string $prelude,
        public array $vars,
        public array $session,
        public array $errors,
        public ?string $input,
        public ?HtmlString $html = null,
    ) {}

    public function withHtml(HtmlString $html): self
    {
        return new self($this->id, $this->title, $this->note, $this->code, $this->prelude, $this->vars, $this->session, $this->errors, $this->input, $html);
    }
}
