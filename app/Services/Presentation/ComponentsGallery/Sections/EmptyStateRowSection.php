<?php

declare(strict_types=1);

namespace App\Services\Presentation\ComponentsGallery\Sections;

use App\Services\Presentation\ComponentsGallery\AbstractSection;
use App\Services\Presentation\ComponentsGallery\Demo;
use App\Services\Presentation\ComponentsGallery\GalleryContext;

final class EmptyStateRowSection extends AbstractSection
{
    public function key(): string
    {
        return 'empty-state.row';
    }

    public function usage(): string
    {
        return '<x-empty-state.row :colspan="4" />';
    }

    public function empty(): Demo
    {
        return $this->demo('empty-state.row.empty', '<div class="tbl-wrap"><table class="tbl"><tbody><x-empty-state.row /></tbody></table></div>');
    }

    /** @return list<Demo> */
    public function data(GalleryContext $context): array
    {
        $table = '<div class="tbl-wrap"><table class="tbl"><thead><tr><th>{t:th_name}</th><th>{t:th_status}</th><th>{t:th_name}</th></tr></thead><tbody>';

        return [
            $this->demo('empty-state.row.custom', $table.'<x-empty-state.row :colspan="3" text="{t:es_custom}" /></tbody></table></div>'),
            $this->demo('empty-state.row.wide', $table.'<x-empty-state.row :colspan="3" /></tbody></table></div>'),
        ];
    }
}
