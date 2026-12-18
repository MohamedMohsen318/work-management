<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery;

interface SectionDefinition
{
    public function key(): string;

    public function usage(): string;

    public function empty(): Demo;

    /** @return list<Demo> */
    public function data(GalleryContext $context): array;
}
