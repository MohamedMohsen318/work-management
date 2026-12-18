<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery;

/** What the page prints for one component: its texts, usage code, empty state and demos. */
final readonly class Section
{
    /**
     * @param  list<string>  $props
     * @param  list<Demo>  $data
     */
    public function __construct(
        public string $key,
        public string $title,
        public string $summary,
        public array $props,
        public string $usage,
        public Demo $empty,
        public array $data,
    ) {}

    /** @param list<Demo> $data */
    public function withDemos(Demo $empty, array $data): self
    {
        return new self($this->key, $this->title, $this->summary, $this->props, $this->usage, $empty, $data);
    }

    /** Every demo of the section, the empty state first. @return list<Demo> */
    public function demos(): array
    {
        return [$this->empty, ...$this->data];
    }
}
