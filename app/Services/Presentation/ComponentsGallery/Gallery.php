<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\HtmlString;

final class Gallery
{
    /** @return list<Section> one per registered component, in page order, every demo already rendered */
    public static function sections(GalleryContext $context): array
    {
        return array_map(
            static function (string $key) use ($context): Section {
                $section = SectionRegistry::section($key, $context);

                return $section->withDemos(
                    self::render($section->empty),
                    array_map(self::render(...), $section->data),
                );
            },
            SectionRegistry::keys(),
        );
    }

    public static function render(Demo $demo): Demo
    {
        return $demo->withHtml(DemoSession::around(
            $demo->errors,
            $demo->session,
            static fn (): HtmlString => new HtmlString(Blade::render($demo->code, $demo->vars, deleteCachedView: true)),
        ));
    }
}
