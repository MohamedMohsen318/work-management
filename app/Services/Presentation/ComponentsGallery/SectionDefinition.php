<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery;

/** What one component declares for the gallery. Its title, summary and props are read from lang by key(). */
interface SectionDefinition
{
    /** The tag name of the component without the x- prefix, for example "badge" or "tasks.health-card". */
    public function key(): string;

    /** The usage snippet, already free of {t:name} tokens. */
    public function usage(): string;

    public function empty(): Demo;

    /** @return list<Demo> */
    public function data(GalleryContext $context): array;
}
